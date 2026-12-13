<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\HasilKpi;
use App\Models\IndikatorKpi;
use App\Models\NilaiSemester;
use App\Models\PelanggaranKaryawan;
use App\Models\PeriodePenilaian;
use App\Models\Pengguna;
use App\Services\KpiService;
use Database\Seeders\IndikatorKpiSeeder;
use Database\Seeders\PredikatNilaiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class KpiResetTest extends TestCase
{
    use MembuatData, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([IndikatorKpiSeeder::class, PredikatNilaiSeeder::class]);
    }

    public function test_reset_nilai_menghapus_semua_hasil_detail_validasi_dan_nilai_semester_periode(): void
    {
        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_reset_nilai');
        $andi = $this->karyawan($this->dept(), 'Andi');
        $budi = $this->karyawan($this->dept('Resin'), 'Budi');
        $this->catatPelanggaranK3($budi, $admin);

        $periode = $this->buatPeriode($admin);
        $this->hitung($admin, $periode);

       $hasil = HasilKpi::where('id_periode', $periode->id_periode)
            ->withCount('detail')
            ->orderByDesc('detail_count')
            ->firstOrFail();
            
        $this->assertGreaterThan(0, $hasil->detail()->count());
        NilaiSemester::create([
            'id_karyawan' => $hasil->id_karyawan,
            'id_hasil_tw_pertama' => $hasil->id_hasil,
            'id_hasil_tw_kedua' => $hasil->id_hasil,
            'tahun' => 2026,
            'semester' => 2,
            'nilai_semester' => $hasil->nilai_triwulan,
            'tanggal_hitung' => now(),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.kpi.penilaian.reset-nilai'), ['periode' => $periode->id_periode])
            ->assertRedirect(route('admin.kpi.penilaian.index', ['periode' => $periode->id_periode]))
            ->assertSessionHas('sukses');

        $this->assertSame(0, HasilKpi::where('id_periode', $periode->id_periode)->count());
        $this->assertSame(0, NilaiSemester::count());
        $this->assertSame(1, PelanggaranKaryawan::where('sumber', 'K3')->count());
        $this->assertSame('Berjalan', $periode->fresh()->status_periode);
    }

    public function test_reset_perhitungan_menghitung_ulang_semua_karyawan_dan_menghapus_status_validasi_lama(): void
    {
        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_reset_hitung');
        $andi = $this->karyawan($this->dept(), 'Andi');
        $budi = $this->karyawan($this->dept('Resin'), 'Budi');
        $this->catatPelanggaranK3($budi, $admin);
        $periode = $this->buatPeriode($admin);
        $this->hitung($admin, $periode);

        $hasilAndi = HasilKpi::where('id_karyawan', $andi->id_karyawan)->where('id_periode', $periode->id_periode)->firstOrFail();
        $hasilAndi->update(['status_validasi' => KpiService::VALIDASI_OK]);

        $this->actingAs($admin)
            ->post(route('admin.kpi.penilaian.reset-perhitungan'), ['periode' => $periode->id_periode])
            ->assertRedirect(route('admin.kpi.penilaian.index', ['periode' => $periode->id_periode]))
            ->assertSessionHas('sukses');

        $hasilBaru = HasilKpi::where('id_periode', $periode->id_periode)->get()->keyBy('id_karyawan');
        $this->assertCount(2, $hasilBaru);
        $this->assertSame(KpiService::VALIDASI_MENUNGGU, $hasilBaru[$andi->id_karyawan]->status_validasi);
        $this->assertSame(KpiService::PERIKSA_BELUM, $hasilBaru[$andi->id_karyawan]->status_periksa);
        $this->assertSame(97.0, (float) $hasilBaru[$budi->id_karyawan]->nilai_triwulan);
        $this->assertSame(1, PelanggaranKaryawan::where('sumber', 'K3')->count());
    }

    public function test_hapus_absensi_menghapus_pelanggaran_otomatis_dan_membatalkan_hasil_kpi_periode(): void
    {
        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_hapus_absen');
        $andi = $this->karyawan($this->dept(), 'Andi');
        $impor = $this->impor($admin);
        $absensi = $this->absensi($andi, $impor, '2026-10-05', '08:20:00', '17:00:00', 'Terlambat');
        $periode = $this->buatPeriode($admin);
        $this->hitung($admin, $periode);

        $this->assertSame(1, PelanggaranKaryawan::where('sumber', 'Absensi')->count());
        $this->assertSame(1, HasilKpi::where('id_periode', $periode->id_periode)->count());

        // Simulasikan penalti yatim dari versi lama (FK absensi sudah NULL).
        $indikator = IndikatorKpi::where('kode_indikator', 'TMK')->firstOrFail();
        PelanggaranKaryawan::create([
            'id_karyawan' => $andi->id_karyawan,
            'id_indikator' => $indikator->id_indikator,
            'id_absensi' => null,
            'id_pencatat' => null,
            'tanggal_pelanggaran' => '2026-10-05',
            'sumber' => 'Absensi',
            'keterangan' => 'Baris yatim lama',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.absensi.hapus', $absensi))
            ->assertRedirect(route('admin.absensi.index', ['bulan' => '2026-10']));

        $this->assertSame(0, PelanggaranKaryawan::where('sumber', 'Absensi')->count());
        $this->assertSame(0, HasilKpi::where('id_periode', $periode->id_periode)->count());
        $this->assertSame('Berjalan', $periode->fresh()->status_periode);
        $this->assertDatabaseMissing('absensi', ['id_absensi' => $absensi->id_absensi]);

        $this->get(route('dashboard'))->assertOk()->assertViewHas('extra', function (array $extra) {
            return $extra['tahapAbsensi'] === false
                && $extra['tahapKonfirmasi'] === false
                && $extra['tahapKpi'] === false
                && $extra['tahapValidasi'] === false;
        });
    }

    private function buatPeriode(Pengguna $admin): PeriodePenilaian
    {
        $this->actingAs($admin)->post(route('admin.kpi.periode.store'), ['tahun' => 2026, 'triwulan' => 4]);

        return PeriodePenilaian::where('tahun', 2026)->where('triwulan', 4)->firstOrFail();
    }

    private function hitung(Pengguna $admin, PeriodePenilaian $periode): void
    {
        $this->actingAs($admin)
            ->post(route('admin.kpi.penilaian.hitung'), ['periode' => $periode->id_periode])
            ->assertSessionHas('sukses');
    }

    private function catatPelanggaranK3($karyawan, Pengguna $admin): void
    {
        $indikator = IndikatorKpi::where('kode_indikator', 'PKK3')->firstOrFail();
        PelanggaranKaryawan::create([
            'id_karyawan' => $karyawan->id_karyawan,
            'id_indikator' => $indikator->id_indikator,
            'id_absensi' => null,
            'id_pencatat' => $admin->id_pengguna,
            'tanggal_pelanggaran' => '2026-10-10',
            'sumber' => 'K3',
            'keterangan' => 'Uji reset KPI',
        ]);
    }
}
