<?php

namespace App\Services;

use App\Domain\Kpi\KpiCalculator;
use App\Models\HasilKpi;
use App\Models\Karyawan;
use App\Models\NilaiSemester;
use App\Models\PeriodePenilaian;
use App\Models\PredikatNilai;
use Illuminate\Support\Str;

class LaporanKpiService
{
    public function semester(int $tahun, int $semester, ?string $idDept = null): array
    {
        [$tw1, $tw2] = KpiCalculator::triwulanDalamSemester($semester);

        $hasil = HasilKpi::with(['periode', 'detail.indikator'])
            ->where('status_validasi', KpiService::VALIDASI_OK)
            ->whereHas('periode', fn ($q) => $q->where('tahun', $tahun)->whereIn('triwulan', [$tw1, $tw2]))
            ->get()
            ->groupBy('id_karyawan');

        $nilaiSemester = NilaiSemester::with('predikat')
            ->where('tahun', $tahun)
            ->where('semester', $semester)
            ->get()
            ->keyBy('id_karyawan');

        $bulanSemester = $semester === 1
            ? [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun']
            : [7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $tahunSingkat = substr((string) $tahun, -2);

        $baris = [];
        foreach ($this->karyawan($idDept, $hasil->keys()->all()) as $k) {
            $milik = $hasil->get($k->id_karyawan, collect());
            $ambil = fn (int $tw) => $milik->first(fn (HasilKpi $h) => (int) $h->periode->triwulan === $tw)?->nilai_triwulan;
            $sem = $nilaiSemester->get($k->id_karyawan);

            $nilaiTw1 = $ambil($tw1);
            $nilaiTw2 = $ambil($tw2);

            $nilaiAkhir = $sem?->nilai_semester;
            if ($nilaiAkhir === null) {
                $terisi = array_values(array_filter([$nilaiTw1, $nilaiTw2], fn ($v) => $v !== null));
                if ($terisi !== []) {
                    $nilaiAkhir = round(array_sum($terisi) / count($terisi), 2);
                }
            }

            $bulanan = [];
            foreach ($bulanSemester as $noBln => $singkatBln) {
                $twTerkait = $noBln <= 3 ? 1 : ($noBln <= 6 ? 2 : ($noBln <= 9 ? 3 : 4));
                $nilaiTwBln = $ambil($twTerkait);
                $bulanan[$noBln] = $nilaiTwBln;
                $bulanan[strtolower($singkatBln)] = $nilaiTwBln;
                $bulanan["{$singkatBln}-{$tahunSingkat}"] = $nilaiTwBln;
            }

            $rekapKriteria = [];
            foreach ($milik as $h) {
                foreach ($h->detail ?? [] as $d) {
                    $frekuensi = (int) ($d->frekuensi ?? 1);
                    $namaIndikator = trim((string) ($d->indikator->nama_indikator ?? ''));
                    $kodeIndikator = trim((string) ($d->indikator->kode_indikator ?? ''));

                    if ($namaIndikator !== '') {
                        $rekapKriteria[$namaIndikator] = ($rekapKriteria[$namaIndikator] ?? 0) + $frekuensi;
                        $rekapKriteria[Str::slug($namaIndikator, '_')] = ($rekapKriteria[Str::slug($namaIndikator, '_')] ?? 0) + $frekuensi;
                    }
                    if ($kodeIndikator !== '') {
                        $rekapKriteria[$kodeIndikator] = ($rekapKriteria[$kodeIndikator] ?? 0) + $frekuensi;
                        $rekapKriteria[Str::slug($kodeIndikator, '_')] = ($rekapKriteria[Str::slug($kodeIndikator, '_')] ?? 0) + $frekuensi;
                    }
                }
            }

            $baris[] = [
                'karyawan' => $k,
                'tw1' => $nilaiTw1,
                'tw2' => $nilaiTw2,
                'semester' => $nilaiAkhir,
                'predikat' => $sem?->predikat?->nama_predikat,
                'kriteria' => $rekapKriteria,
                'bulanan' => $bulanan,
            ];
        }

        usort($baris, function (array $a, array $b) {
            if ($a['semester'] === null && $b['semester'] === null) {
                return strcmp($a['karyawan']->nama_karyawan, $b['karyawan']->nama_karyawan);
            }
            if ($a['semester'] === null) {
                return 1;
            }
            if ($b['semester'] === null) {
                return -1;
            }

            return $b['semester'] <=> $a['semester'];
        });

        return ['baris' => $baris] + $this->statistik(array_column($baris, 'semester'));
    }

    public function tahunan(int $tahun, ?string $idDept = null): array
    {
        $hasil = HasilKpi::with('periode')
            ->where('status_validasi', KpiService::VALIDASI_OK)
            ->whereHas('periode', fn ($q) => $q->where('tahun', $tahun))
            ->get()
            ->groupBy('id_karyawan');
        $semester = NilaiSemester::where('tahun', $tahun)->get()->groupBy('id_karyawan');

        $baris = [];
        foreach ($this->karyawan($idDept, $hasil->keys()->all()) as $k) {
            $milik = $hasil->get($k->id_karyawan, collect());
            $tw = [];
            for ($i = 1; $i <= 4; $i++) {
                $tw[$i] = $milik->first(fn (HasilKpi $h) => (int) $h->periode->triwulan === $i)?->nilai_triwulan;
            }
            $sem = $semester->get($k->id_karyawan, collect());
            $baris[] = [
                'karyawan' => $k,
                'tw' => $tw,
                'smt1' => $sem->firstWhere('semester', 1)?->nilai_semester,
                'smt2' => $sem->firstWhere('semester', 2)?->nilai_semester,
            ];
        }

        return $baris;
    }

    public function rataPerDepartemen(int $tahun, int $triwulan): array
    {
        $hasil = HasilKpi::with('karyawan.departemen')
            ->where('status_validasi', KpiService::VALIDASI_OK)
            ->whereHas('periode', fn ($q) => $q->where('tahun', $tahun)->where('triwulan', $triwulan))
            ->get()
            ->groupBy(fn (HasilKpi $h) => $h->karyawan?->departemen?->nama_dept ?? 'Tanpa departemen');

        $hasilAkhir = [];
        foreach ($hasil as $nama => $daftar) {
            $hasilAkhir[] = ['dept' => $nama, 'rata' => round((float) $daftar->avg('nilai_triwulan'), 1), 'jumlah' => $daftar->count()];
        }
        usort($hasilAkhir, fn ($a, $b) => strcmp($a['dept'], $b['dept']));

        return $hasilAkhir;
    }

    public function ringkasanPeriode(string $idPeriode, ?string $idDept = null): array
    {
        $hasil = HasilKpi::with('predikat')
            ->where('id_periode', $idPeriode)
            ->when($idDept, fn ($q) => $q->whereHas('karyawan', fn ($k) => $k->where('id_dept', $idDept)))
            ->get();

        $sebaran = [];
        foreach (PredikatNilai::where('status_predikat', 'Aktif')->orderByDesc('nilai_min')->get() as $p) {
            $sebaran[$p->nama_predikat] = 0;
        }
        foreach ($hasil as $h) {
            $nama = $h->predikat?->nama_predikat ?? 'Tanpa predikat';
            $sebaran[$nama] = ($sebaran[$nama] ?? 0) + 1;
        }

        return [
            'rata' => $hasil->isEmpty() ? null : round((float) $hasil->avg('nilai_triwulan'), 1),
            'jumlah' => $hasil->count(),
            'sebaran' => $sebaran,
        ];
    }

    public function daftarSemester(): array
    {
        $unik = [];
        foreach (PeriodePenilaian::orderByDesc('tahun')->orderByDesc('triwulan')->get(['tahun', 'triwulan']) as $p) {
            $semester = KpiCalculator::semesterDariTriwulan((int) $p->triwulan);
            $kunci = $p->tahun . '-' . $semester;
            $unik[$kunci] = [
                'tahun' => (int) $p->tahun,
                'semester' => $semester,
                'label' => "Semester {$semester} {$p->tahun}",
                'nilai' => $kunci,
            ];
        }

        return array_values($unik);
    }

    private function statistik(array $nilai): array
    {
        $ada = array_values(array_filter($nilai, fn ($n) => $n !== null));

        return [
            'rata' => $ada === [] ? null : round(array_sum($ada) / count($ada), 1),
            'tertinggi' => $ada === [] ? null : max($ada),
            'terendah' => $ada === [] ? null : min($ada),
            'jumlah' => count($ada),
        ];
    }

    private function karyawan(?string $idDept, array $idTambahan)
    {
        return Karyawan::with('departemen')
            ->when($idDept, fn ($q) => $q->where('id_dept', $idDept))
            ->where(function ($q) use ($idTambahan) {
                $q->where('status_karyawan', 'Aktif')->orWhereIn('id_karyawan', $idTambahan);
            })
            ->orderBy('nama_karyawan')
            ->get();
    }
}