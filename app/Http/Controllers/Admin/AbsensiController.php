<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Attendance\AttendanceRules;
use App\Http\Controllers\Concerns\MemakaiBulan;
use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\KesalahanAbsensi;
use App\Models\KonfirmasiAbsensi;
use App\Models\PelanggaranKaryawan;
use App\Models\PeriodePenilaian;
use App\Models\ShiftKerja;
use App\Services\AbsensiImportService;
use App\Services\KpiService;
use App\Support\Format;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Throwable;

class AbsensiController extends Controller
{
    use MemakaiBulan;

    /** Ukuran file maksimal (KB) */
    private const MAKS_UKURAN_KB = 2048;

    public function index(Request $request)
    {
        $bulan = $this->bulanDipilih($request, $this->bulanDariTanggal(Absensi::max('tanggal_absen')));
        [$awal, $akhir, $pakaiTanggal] = $this->rentangFilter($request, $bulan);

        $dasar = fn () => Absensi::whereBetween('tanggal_absen', [$awal, $akhir]);

        // Data "perlu konfirmasi": status Perlu Dicek, atau masih punya catatan kesalahan yang belum selesai.
        $perluKonfirmasi = fn ($q) => $q->where(function ($w) {
            $w->where('status_kehadiran', AttendanceRules::PERLU_DICEK)
                ->orWhereHas('kesalahan', fn ($k) => $k->where('status_perbaikan', '!=', 'Selesai'));
        });
        $tidakPerluKonfirmasi = fn ($q) => $q
            ->where('status_kehadiran', '!=', AttendanceRules::PERLU_DICEK)
            ->whereDoesntHave('kesalahan', fn ($k) => $k->where('status_perbaikan', '!=', 'Selesai'));

        $ringkasan = [
            'total' => $dasar()->count(),
            'terlambat' => $dasar()->whereIn('status_kehadiran', [AttendanceRules::TERLAMBAT, AttendanceRules::TERLAMBAT_PULANG_AWAL])->count(),
            'belum' => $perluKonfirmasi($dasar())->count(),
            'bermasalah' => $dasar()->where('status_kehadiran', AttendanceRules::PERLU_DICEK)->count(),
        ];

        $daftar = Absensi::with(['karyawan', 'jadwal.shift', 'kesalahan'])
            ->whereBetween('tanggal_absen', [$awal, $akhir])
            ->when($request->filled('q'), function ($q) use ($request) {
                $kata = Format::like((string) $request->input('q'));
                $q->whereHas('karyawan', fn ($k) => $k->where('nama_karyawan', 'like', $kata)->orWhere('nip', 'like', $kata));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status_kehadiran', $request->input('status')))
            ->when($request->filled('shift'), fn ($q) => $q->whereHas('jadwal', fn ($j) => $j->where('id_shift', $request->input('shift'))))
            ->when($request->filled('karyawan'), fn ($q) => $q->where('id_karyawan', $request->input('karyawan')))
            ->when($request->input('konfirmasi') === 'perlu', fn ($q) => $perluKonfirmasi($q))
            ->when($request->input('konfirmasi') === 'tidak', fn ($q) => $tidakPerluKonfirmasi($q))
            ->orderBy('tanggal_absen')
            ->orderBy(Karyawan::select('nama_karyawan')->whereColumn('karyawan.id_karyawan', 'absensi.id_karyawan'))
            ->paginate(20)
            ->withQueryString();

        return view('admin.absensi.index', [
            'daftar' => $daftar,
            'ringkasan' => $ringkasan,
            'bulan' => $bulan,
            'pakaiTanggal' => $pakaiTanggal,
            'awal' => $awal,
            'akhir' => $akhir,
            'statusPilihan' => array_merge(AttendanceRules::statusPilihan(), [AttendanceRules::PERLU_DICEK]),
            'shiftPilihan' => ShiftKerja::orderBy('nama_shift')->get(['id_shift', 'nama_shift']),
            'karyawanPilihan' => Karyawan::whereIn('id_karyawan', $dasar()->select('id_karyawan'))
                ->orderBy('nama_karyawan')
                ->get(['id_karyawan', 'nama_karyawan']),
        ]);
    }

    /** Hapus satu data absensi (beserta catatan konfirmasinya) */
    public function hapus(Absensi $absensi, KpiService $kpi)
    {
        $bulan = $absensi->tanggal_absen->format('Y-m');
        DB::transaction(fn () => $this->hapusAbsensi(Absensi::whereKey($absensi->getKey()), $kpi));

        return redirect()->route('admin.absensi.index', ['bulan' => $bulan])
            ->with('sukses', 'Data absensi dihapus.');
    }

    /** Bersihkan semua data absensi pada periode yang sedang ditampilkan (bulan atau rentang tanggal) */
    public function bersihkan(Request $request, KpiService $kpi)
    {
        $bulan = $this->bulanDipilih($request);
        [$awal, $akhir] = $this->rentangFilter($request, $bulan);

        $jumlah = DB::transaction(fn () => $this->hapusAbsensi(
            Absensi::whereBetween('tanggal_absen', [$awal, $akhir]), $kpi
        ));

        return redirect()
            ->route('admin.absensi.index', $request->only(['bulan', 'dari', 'sampai']))
            ->with('sukses', $jumlah . ' data absensi dibersihkan. Impor ulang file Excel bila perlu.');
    }

    /** Hapus absensi (+ catatan kesalahan/konfirmasi dan jadwal hasil impor yang tidak terpakai lagi). */
    private function hapusAbsensi($query, KpiService $kpi): int
    {
        $daftar = $query->get(['id_absensi', 'id_karyawan', 'tanggal_absen']);
        if ($daftar->isEmpty()) {
            return 0;
        }

        $ids = $daftar->pluck('id_absensi')->all();
        $tanggal = $daftar->pluck('tanggal_absen')->map(fn ($nilai) => $nilai->toDateString());
        $tanggalAwal = $tanggal->min();
        $tanggalAkhir = $tanggal->max();

        // Hasil KPI menjadi tidak berlaku jika absensi sumber perhitungannya dihapus.
        // Cari periode yang bersinggungan dengan rentang tanggal absensi yang dihapus.
        $periodeIds = PeriodePenilaian::whereDate('tanggal_mulai', '<=', $tanggalAkhir)
            ->whereDate('tanggal_selesai', '>=', $tanggalAwal)
            ->pluck('id_periode');
        foreach ($periodeIds as $idPeriode) {
            $kpi->resetHasilTriwulan($idPeriode);
        }

        // Hapus penalti otomatis sebelum absensi dihapus karena FK id_absensi
        // memakai nullOnDelete; jika terlambat, penalti lama akan menjadi yatim.
        PelanggaranKaryawan::where('sumber', 'Absensi')->whereIn('id_absensi', $ids)->delete();
        // Bersihkan juga baris yatim dari versi data lama yang FK-nya sudah menjadi NULL.
        foreach ($daftar as $baris) {
            PelanggaranKaryawan::where('sumber', 'Absensi')
                ->where('id_karyawan', $baris->id_karyawan)
                ->whereDate('tanggal_pelanggaran', $baris->tanggal_absen->toDateString())
                ->delete();
        }
        KesalahanAbsensi::whereIn('id_absensi', $ids)->delete();
        KonfirmasiAbsensi::whereIn('id_absensi', $ids)->delete();
        Absensi::whereIn('id_absensi', $ids)->delete();

        // Jadwal shift adalah data penjadwalan tersendiri; menghapus baris absensi
        // tidak boleh ikut menghapus jadwal yang mungkin dibuat/diatur admin.

        return count($ids);
    }

    /**
     * Rentang tampilan: bila "dari" dan/atau "sampai" diisi dipakai rentang tanggal itu,
     * selain itu satu bulan penuh.
     *
     * @return array{0:string,1:string,2:bool} tanggal awal, akhir (Y-m-d), dan apakah memakai rentang tanggal
     */
    private function rentangFilter(Request $request, string $bulan): array
    {
        $dari = $this->tanggalValid($request->input('dari'));
        $sampai = $this->tanggalValid($request->input('sampai'));

        if ($dari === null && $sampai === null) {
            [$awal, $akhir] = $this->rentangBulan($bulan);

            return [$awal, $akhir, false];
        }

        // Jika hanya satu batas tanggal diisi, gunakan batas bulan sebagai pasangan.
        // Contoh: hanya 'dari' berarti dari tanggal tersebut sampai akhir bulan terpilih.
        [$awalBulan, $akhirBulan] = $this->rentangBulan($bulan);
        $dari ??= $awalBulan;
        $sampai ??= $akhirBulan;
        if ($dari > $sampai) {
            [$dari, $sampai] = [$sampai, $dari];
        }

        return [$dari, $sampai, true];
    }

    private function tanggalValid(mixed $nilai): ?string
    {
        $nilai = (string) $nilai;
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $nilai, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $nilai;
    }

    public function formImpor()
    {
        return view('admin.absensi.impor', ['pratinjau' => null]);
    }

    /** Pratinjau impor */
    public function pratinjau(Request $request, AbsensiImportService $layanan)
    {
        $request->validate([
            'berkas' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:' . self::MAKS_UKURAN_KB],
        ], [
            'berkas.required' => 'Pilih file rekap absensi dari mesin.',
            'berkas.mimes' => 'File harus berformat .xlsx, .xls, atau .csv.',
            'berkas.max' => 'Ukuran file maksimal 2 MB. Bagi data menjadi beberapa file bila lebih besar.',
        ]);

        $berkas = $request->file('berkas');

        try {
            $pratinjau = $layanan->pratinjau($berkas->getRealPath());
            if ($pratinjau['tanggal_awal'] === null) {
                return back()->withErrors(['berkas' => 'Tidak ada baris scan yang terbaca di file.']);
            }
            $token = base64_encode((string) file_get_contents($berkas->getRealPath()));
        } catch (Throwable $e) {
            report($e);
            $pesan = $e instanceof InvalidArgumentException
                ? $e->getMessage()
                : 'File tidak dapat dibaca. Pastikan formatnya benar dan tidak rusak.';

            return back()->withErrors(['berkas' => $pesan]);
        }

        return view('admin.absensi.impor', [
            'pratinjau' => $pratinjau,
            'token' => $token,
            'namaFile' => $berkas->getClientOriginalName(),
        ]);
    }

    /** Proses impor */
    public function proses(Request $request, AbsensiImportService $layanan): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string', 'max:' . (int) (self::MAKS_UKURAN_KB * 1024 * 1.4)],
            'nama_file' => ['required', 'string', 'max:255'],
        ]);

        $isi = base64_decode($data['token'], true);
        if ($isi === false || $isi === '' || strlen($isi) > self::MAKS_UKURAN_KB * 1024) {
            return redirect()->route('admin.absensi.impor')
                ->with('galat', 'Data file tidak valid atau terlalu besar. Silakan unggah ulang.');
        }

        $sementara = tempnam(sys_get_temp_dir(), 'impor');
        file_put_contents($sementara, $isi);

        try {
            $hasil = $layanan->import(
                $sementara,
                null,
                $request->user()->id_pengguna,
                $data['nama_file']
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.absensi.impor')->with('galat', $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('admin.absensi.impor')->with('galat', 'Impor gagal diproses. Tidak ada data yang tersimpan.');
        } finally {
            @unlink($sementara);
        }

        $pesan = sprintf(
            'Impor selesai: %d absensi baru, %d diperbarui, %d jadwal shift terisi otomatis, %d data perlu dicek.',
            $hasil['absensi_dibuat'],
            $hasil['absensi_diperbarui'],
            $hasil['jadwal_dibuat'] ?? 0,
            $hasil['kesalahan_dicatat']
        );
        $redirect = redirect()->route('admin.absensi.index', ['bulan' => $hasil['periode']])->with('sukses', $pesan);

        if ($hasil['tidak_cocok'] !== []) {
            $contoh = implode(', ', array_slice($hasil['tidak_cocok'], 0, 8));
            $lebih = count($hasil['tidak_cocok']) > 8 ? ' dan lainnya' : '';
            $redirect->with('peringatan', count($hasil['tidak_cocok']) . ' NIP/nama di file tidak cocok dengan data karyawan aktif: ' . $contoh . $lebih . '.');
        }

        return $redirect;
    }
}