<?php

namespace App\Http\Controllers\K3;

use App\Http\Controllers\Controller;
use App\Models\IndikatorKpi;
use App\Models\PelanggaranKaryawan;
use App\Models\PeriodePenilaian;
use App\Services\PelanggaranK3Service;
use App\Support\Format;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Petugas K3 mencatat pelanggaran K3 dan surat peringatan; catatan ini ikut menurunkan nilai kedisiplinan. */
class PelanggaranController extends Controller
{
    public function __construct(private PelanggaranK3Service $layanan)
    {
    }

    public function index(Request $request)
    {
        $rentang = $this->layanan->rentang($request->input('periode'));
        $kata = trim((string) $request->input('q', ''));

        $dasar = PelanggaranKaryawan::query()
            ->where('sumber', PelanggaranKaryawan::SUMBER_K3)
            ->whereBetween('tanggal_pelanggaran', [$rentang['awal'], $rentang['akhir']]);

        $daftar = (clone $dasar)
            ->with(['karyawan.departemen', 'indikator', 'pencatat.karyawan'])
            ->when($kata !== '', fn ($q) => $q->whereHas(
                'karyawan',
                fn ($k) => $k->where('nama_karyawan', 'like', Format::like($kata))
            ))
            ->when($request->filled('indikator'), fn ($q) => $q->where('id_indikator', $request->input('indikator')))
            ->orderByDesc('tanggal_pelanggaran')
            ->orderBy('id_pelanggaran')
            ->paginate(10)
            ->withQueryString();

        $rekap = $this->layanan->rekapPerKaryawan($rentang['awal'], $rentang['akhir']);

        return view('k3.pelanggaran.index', [
            'daftar' => $daftar,
            'periode' => $rentang['periode'],
            'daftarPeriode' => PeriodePenilaian::orderByDesc('tahun')->orderByDesc('triwulan')->get(),
            'daftarIndikator' => IndikatorKpi::untukK3()->orderBy('bobot_poin')->get(),
            'ringkasan' => [
                'total' => (clone $dasar)->count(),
                'karyawan' => $rekap->count(),
                'poin' => (int) $rekap->sum('poin'),
                'saya' => (clone $dasar)->where('id_pencatat', $request->user()->id_pengguna)->count(),
            ],
            'pengguna' => $request->user(),
            'terkunci' => $this->layanan->idTerkunci($daftar->items()),
        ]);
    }

    public function create(Request $request)
    {
        return view('k3.pelanggaran.form', $this->dataForm($request, null) + [
            // ?karyawan=... dipakai tombol "Catat" di halaman rekap
            'karyawanTerpilih' => $request->input('karyawan'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->aturan(), $this->pesan());

        try {
            $this->layanan->catat($request->user(), $data);
        } catch (DomainException $e) {
            return back()->withInput()->with('galat', $e->getMessage());
        }

        return $this->selesai('Pelanggaran berhasil dicatat dan akan mengurangi nilai kedisiplinan karyawan.', $data);
    }

    public function edit(Request $request, PelanggaranKaryawan $pelanggaran)
    {
        $this->pastikanMilik($request, $pelanggaran);

        return view('k3.pelanggaran.form', $this->dataForm($request, $pelanggaran) + [
            'karyawanTerpilih' => $pelanggaran->id_karyawan,
        ]);
    }

    public function update(Request $request, PelanggaranKaryawan $pelanggaran): RedirectResponse
    {
        $this->pastikanMilik($request, $pelanggaran);
        $data = $request->validate($this->aturan(), $this->pesan());

        try {
            $this->layanan->ubah($pelanggaran, $request->user(), $data);
        } catch (DomainException $e) {
            return back()->withInput()->with('galat', $e->getMessage());
        }

        return $this->selesai('Catatan pelanggaran berhasil diperbarui.', $data);
    }

    public function destroy(Request $request, PelanggaranKaryawan $pelanggaran): RedirectResponse
    {
        $this->pastikanMilik($request, $pelanggaran);

        try {
            $this->layanan->hapus($pelanggaran);
        } catch (DomainException $e) {
            return redirect()->route('k3.pelanggaran.index')->with('galat', $e->getMessage());
        }

        return redirect()->route('k3.pelanggaran.index')->with('sukses', 'Catatan pelanggaran dihapus.');
    }

    /** @return array<string,mixed> */
    private function dataForm(Request $request, ?PelanggaranKaryawan $pelanggaran): array
    {
        return [
            'pelanggaran' => $pelanggaran,
            'daftarKaryawan' => $this->layanan->daftarKaryawan($request->user()),
            'daftarIndikator' => IndikatorKpi::untukK3()->orderBy('bobot_poin')->get(),
        ];
    }

    /** @return array<string,mixed> */
    private function aturan(): array
    {
        return [
            'id_karyawan' => ['required', 'string'],
            'id_indikator' => ['required', 'string'],
            'tanggal_pelanggaran' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'keterangan' => ['required', 'string', 'min:5', 'max:500'],
        ];
    }

    /** @return array<string,string> */
    private function pesan(): array
    {
        return [
            'id_karyawan.required' => 'Pilih karyawan yang melanggar.',
            'id_indikator.required' => 'Pilih jenis pelanggaran.',
            'tanggal_pelanggaran.required' => 'Tanggal pelanggaran wajib diisi.',
            'tanggal_pelanggaran.date_format' => 'Format tanggal tidak valid.',
            'tanggal_pelanggaran.before_or_equal' => 'Tanggal pelanggaran tidak boleh di masa depan.',
            'keterangan.required' => 'Uraikan kejadian atau nomor surat sebagai keterangan.',
            'keterangan.min' => 'Keterangan minimal 5 karakter.',
            'keterangan.max' => 'Keterangan maksimal 500 karakter.',
        ];
    }

    private function pastikanMilik(Request $request, PelanggaranKaryawan $pelanggaran): void
    {
        abort_unless(
            $this->layanan->milikPencatat($pelanggaran, $request->user()),
            403,
            'Catatan ini dibuat oleh pengguna lain atau bukan catatan K3.'
        );
    }

    /** @param array<string,mixed> $data */
    private function selesai(string $pesan, array $data): RedirectResponse
    {
        $alihan = redirect()->route('k3.pelanggaran.index')->with('sukses', $pesan);

        if ($this->layanan->perluHitungUlang($data['id_karyawan'], $data['tanggal_pelanggaran'])) {
            $alihan->with('peringatan', 'Nilai KPI periode ini sudah dihitung. Minta admin menghitung ulang agar catatan ini masuk ke nilainya.');
        }

        return $alihan;
    }
}
