<?php

namespace App\Services;

use App\Models\HasilKpi;
use App\Models\IndikatorKpi;
use App\Models\Karyawan;
use App\Models\PelanggaranKaryawan;
use App\Models\PeriodePenilaian;
use App\Models\Pengguna;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Pencatatan pelanggaran K3 / surat peringatan oleh Petugas K3.
 *
 * Catatan masuk ke tabel pelanggaran_karyawan dengan sumber "K3" dan langsung ikut dihitung sebagai
 * pengurang nilai kedisiplinan (lihat KpiService::hitungTriwulan dan pratinjau). Pelanggaran dari absensi
 * dibuat ulang setiap perhitungan, sedangkan catatan K3 tidak pernah dihapus oleh perhitungan.
 */
class PelanggaranK3Service
{
    /**
     * Rentang tanggal untuk tampilan rekap. Memakai periode yang dipilih; bila tidak ada, periode terbaru;
     * bila belum ada periode sama sekali, triwulan kalender berjalan.
     *
     * @return array{periode:?PeriodePenilaian, awal:string, akhir:string}
     */
    public function rentang(?string $idPeriode = null): array
    {
        $periode = $idPeriode ? PeriodePenilaian::find($idPeriode) : null;
        $periode ??= PeriodePenilaian::orderByDesc('tahun')->orderByDesc('triwulan')->first();

        if ($periode) {
            return [
                'periode' => $periode,
                'awal' => $periode->tanggal_mulai->toDateString(),
                'akhir' => $periode->tanggal_selesai->toDateString(),
            ];
        }

        return [
            'periode' => null,
            'awal' => now()->startOfQuarter()->toDateString(),
            'akhir' => now()->endOfQuarter()->toDateString(),
        ];
    }

    /** Hasil KPI karyawan pada periode yang memuat tanggal tersebut (bila periodenya ada dan sudah dihitung). */
    public function hasilTerkait(string $idKaryawan, string $tanggal): ?HasilKpi
    {
        $periode = PeriodePenilaian::whereDate('tanggal_mulai', '<=', $tanggal)
            ->whereDate('tanggal_selesai', '>=', $tanggal)
            ->first();
        if (! $periode) {
            return null;
        }

        return HasilKpi::with('periode')
            ->where('id_karyawan', $idKaryawan)
            ->where('id_periode', $periode->id_periode)
            ->first();
    }

    /**
     * Nilai yang sudah divalidasi admin tidak dihitung ulang, jadi catatan pada periode itu dikunci
     * supaya nilai tervalidasi tidak berbeda dengan catatan pelanggarannya.
     */
    public function pastikanBolehDiubah(string $idKaryawan, string $tanggal): void
    {
        $hasil = $this->hasilTerkait($idKaryawan, $tanggal);
        if ($hasil && $hasil->status_validasi === KpiService::VALIDASI_OK) {
            throw new DomainException(
                'Nilai KPI karyawan ini pada ' . ($hasil->periode->nama_periode ?? 'periode tersebut')
                . ' sudah divalidasi admin, jadi catatan pada tanggal itu tidak bisa ditambah, diubah, atau dihapus. '
                . 'Hubungi admin bila hasilnya perlu dikembalikan.'
            );
        }
    }

    /**
     * True bila nilai KPI periode terkait sudah dihitung (belum divalidasi), sehingga admin perlu menghitung
     * ulang agar catatan ini masuk ke nilainya.
     */
    public function perluHitungUlang(string $idKaryawan, string $tanggal): bool
    {
        return $this->hasilTerkait($idKaryawan, $tanggal) !== null;
    }

    /**
     * Id catatan yang terkunci karena nilai KPI periodenya sudah divalidasi (satu query untuk satu halaman).
     *
     * @param iterable<PelanggaranKaryawan> $daftar
     * @return array<string,true>
     */
    public function idTerkunci(iterable $daftar): array
    {
        $daftar = collect($daftar);
        if ($daftar->isEmpty()) {
            return [];
        }

        $valid = HasilKpi::with('periode')
            ->where('status_validasi', KpiService::VALIDASI_OK)
            ->whereIn('id_karyawan', $daftar->pluck('id_karyawan')->unique()->all())
            ->get()
            ->groupBy('id_karyawan');

        $terkunci = [];
        foreach ($daftar as $p) {
            $tanggal = $p->tanggal_pelanggaran->toDateString();
            foreach ($valid->get($p->id_karyawan, []) as $h) {
                if ($h->periode
                    && $tanggal >= $h->periode->tanggal_mulai->toDateString()
                    && $tanggal <= $h->periode->tanggal_selesai->toDateString()) {
                    $terkunci[$p->id_pelanggaran] = true;
                }
            }
        }

        return $terkunci;
    }

    /** @param array{id_karyawan:string,id_indikator:string,tanggal_pelanggaran:string,keterangan:string} $data */
    public function catat(Pengguna $pencatat, array $data): PelanggaranKaryawan
    {
        $this->periksaIsian($pencatat, $data);
        $this->pastikanBolehDiubah($data['id_karyawan'], $data['tanggal_pelanggaran']);

        return PelanggaranKaryawan::create([
            'id_karyawan' => $data['id_karyawan'],
            'id_indikator' => $data['id_indikator'],
            'id_absensi' => null,
            'id_pencatat' => $pencatat->id_pengguna,
            'tanggal_pelanggaran' => $data['tanggal_pelanggaran'],
            'sumber' => PelanggaranKaryawan::SUMBER_K3,
            'keterangan' => $data['keterangan'],
        ]);
    }

    /** @param array{id_karyawan:string,id_indikator:string,tanggal_pelanggaran:string,keterangan:string} $data */
    public function ubah(PelanggaranKaryawan $pelanggaran, Pengguna $pencatat, array $data): PelanggaranKaryawan
    {
        $this->periksaIsian($pencatat, $data);
        // keadaan lama dan baru sama-sama harus belum terkunci
        $this->pastikanBolehDiubah($pelanggaran->id_karyawan, $pelanggaran->tanggal_pelanggaran->toDateString());
        $this->pastikanBolehDiubah($data['id_karyawan'], $data['tanggal_pelanggaran']);

        $pelanggaran->update([
            'id_karyawan' => $data['id_karyawan'],
            'id_indikator' => $data['id_indikator'],
            'tanggal_pelanggaran' => $data['tanggal_pelanggaran'],
            'keterangan' => $data['keterangan'],
        ]);

        return $pelanggaran->refresh();
    }

    public function hapus(PelanggaranKaryawan $pelanggaran): void
    {
        $this->pastikanBolehDiubah($pelanggaran->id_karyawan, $pelanggaran->tanggal_pelanggaran->toDateString());
        $pelanggaran->delete();
    }

    /** Hanya pencatat aslinya yang boleh mengubah/menghapus, dan hanya untuk catatan sumber K3. */
    public function milikPencatat(PelanggaranKaryawan $pelanggaran, Pengguna $pencatat): bool
    {
        return $pelanggaran->sumber === PelanggaranKaryawan::SUMBER_K3
            && $pelanggaran->id_pencatat === $pencatat->id_pengguna;
    }

    /**
     * Rekap catatan K3 per karyawan pada rentang tanggal. Poin hanya dari indikator yang aktif
     * (indikator nonaktif tidak ikut dihitung di KPI).
     *
     * @return \Illuminate\Support\Collection<string, object{id_karyawan:string, jumlah:int, poin:int}>
     */
    public function rekapPerKaryawan(string $awal, string $akhir)
    {
        return PelanggaranKaryawan::query()
            ->join('indikator_kpi', 'indikator_kpi.id_indikator', '=', 'pelanggaran_karyawan.id_indikator')
            ->where('pelanggaran_karyawan.sumber', PelanggaranKaryawan::SUMBER_K3)
            ->whereBetween('pelanggaran_karyawan.tanggal_pelanggaran', [$awal, $akhir])
            ->where('indikator_kpi.status_indikator', 'Aktif')
            ->selectRaw('pelanggaran_karyawan.id_karyawan as id_karyawan, COUNT(*) as jumlah, SUM(indikator_kpi.bobot_poin) as poin')
            ->groupBy('pelanggaran_karyawan.id_karyawan')
            ->get()
            ->keyBy('id_karyawan');
    }

    /**
     * Jumlah dan poin per indikator pada rentang tanggal (untuk grafik dashboard).
     *
     * @return array<int,array{kode:string,nama:string,jumlah:int,poin:int}>
     */
    public function rekapPerIndikator(string $awal, string $akhir): array
    {
        $jumlah = PelanggaranKaryawan::query()
            ->where('sumber', PelanggaranKaryawan::SUMBER_K3)
            ->whereBetween('tanggal_pelanggaran', [$awal, $akhir])
            ->selectRaw('id_indikator, COUNT(*) as jumlah')
            ->groupBy('id_indikator')
            ->pluck('jumlah', 'id_indikator');

        $hasil = [];
        foreach (IndikatorKpi::whereIn('kode_indikator', IndikatorKpi::KODE_K3)->orderBy('bobot_poin')->get() as $i) {
            $n = (int) ($jumlah[$i->id_indikator] ?? 0);
            $hasil[] = [
                'kode' => $i->kode_indikator,
                'nama' => $i->nama_indikator,
                'jumlah' => $n,
                'poin' => $n * (int) $i->bobot_poin,
            ];
        }

        return $hasil;
    }

    /** Karyawan aktif yang boleh dikenai catatan (bukan pencatat sendiri). */
    public function daftarKaryawan(Pengguna $pencatat): Collection
    {
        return Karyawan::with('departemen')
            ->where('status_karyawan', 'Aktif')
            ->when($pencatat->id_karyawan, fn ($q) => $q->where('id_karyawan', '!=', $pencatat->id_karyawan))
            ->orderBy('nama_karyawan')
            ->get();
    }

    /** @param array<string,mixed> $data */
    private function periksaIsian(Pengguna $pencatat, array $data): void
    {
        if ($pencatat->id_karyawan !== null && $data['id_karyawan'] === $pencatat->id_karyawan) {
            throw ValidationException::withMessages([
                'id_karyawan' => 'Anda tidak dapat mencatat pelanggaran untuk diri sendiri.',
            ]);
        }

        $aktif = Karyawan::where('id_karyawan', $data['id_karyawan'])->where('status_karyawan', 'Aktif')->exists();
        if (! $aktif) {
            throw ValidationException::withMessages(['id_karyawan' => 'Karyawan tidak ditemukan atau tidak aktif.']);
        }

        if (! IndikatorKpi::untukK3()->where('id_indikator', $data['id_indikator'])->exists()) {
            throw ValidationException::withMessages(['id_indikator' => 'Jenis pelanggaran tidak valid atau sudah nonaktif.']);
        }
    }
}
