<?php

namespace Tests\Feature;

use App\Models\HasilKpi;
use App\Models\IndikatorKpi;
use App\Models\PelanggaranKaryawan;
use App\Models\PeriodePenilaian;
use App\Models\Pengguna;
use App\Services\KpiService;
use Database\Seeders\IndikatorKpiSeeder;
use Database\Seeders\PredikatNilaiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class PetugasK3Test extends TestCase
{
    use MembuatData, RefreshDatabase;

    private Pengguna $petugas;
    private $karyawanPetugas;
    private $budi;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([IndikatorKpiSeeder::class, PredikatNilaiSeeder::class]);

        $dept = $this->dept();
        $this->karyawanPetugas = $this->karyawan($dept, 'Sari Petugas');
        $this->petugas = $this->akun(Pengguna::ROLE_PETUGAS_K3, $this->karyawanPetugas, 'petugas_k3_uji');
        $this->budi = $this->karyawan($dept, 'Budi Operator');
    }

    private function indikator(string $kode): IndikatorKpi
    {
        return IndikatorKpi::where('kode_indikator', $kode)->firstOrFail();
    }

    private function periodeBerjalan(): PeriodePenilaian
    {
        return PeriodePenilaian::create([
            'nama_periode' => 'Periode Uji',
            'tahun' => now()->year,
            'triwulan' => now()->quarter,
            'tanggal_mulai' => now()->startOfQuarter()->toDateString(),
            'tanggal_selesai' => now()->endOfQuarter()->toDateString(),
            'status_periode' => 'Berjalan',
        ]);
    }

    /** @return array<string,string> */
    private function isian(string $kode = 'SP1', array $ubah = []): array
    {
        return array_merge([
            'id_karyawan' => $this->budi->id_karyawan,
            'id_indikator' => $this->indikator($kode)->id_indikator,
            'tanggal_pelanggaran' => now()->toDateString(),
            'keterangan' => 'Tidak memakai APD di area produksi',
        ], $ubah);
    }

    public function test_peran_petugas_k3_punya_nama_dan_semua_halamannya_terbuka(): void
    {
        $this->assertSame('Petugas K3', $this->petugas->namaPeran());
        $this->periodeBerjalan();

        $this->actingAs($this->petugas);
        $this->get(route('dashboard'))->assertOk()->assertDontSee('Halo, Sari Petugas')->assertSee('Pelanggaran terbaru')->assertSee('Karyawan perlu perhatian');
        $this->get(route('k3.pelanggaran.index'))->assertOk()->assertSee('Daftar pelanggaran K3');
        $this->get(route('k3.pelanggaran.create'))->assertOk()->assertSee('Formulir Pelanggaran K3');
        $this->get(route('k3.rekap'))->assertOk()->assertSee('Budi Operator');
        // menu sidebar dan fitur karyawan ("saya") tetap tersedia
        $this->get(route('k3.rekap'))->assertSee('Catat Pelanggaran');
        $this->get(route('saya.kehadiran'))->assertOk();
        // Dashboard K3 menampilkan pintasan konfirmasi kehadiran milik petugas.
        $this->get(route('saya.konfirmasi'))->assertOk();
    }

    public function test_peran_lain_tidak_boleh_mengakses_fitur_k3(): void
    {
        $dept = $this->dept();
        $akunLain = [
            $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji'),
            $this->akun(Pengguna::ROLE_KARYAWAN, $this->karyawan($dept, 'Karyawan Biasa')),
            $this->akun(Pengguna::ROLE_KEPALA_UNIT, $this->karyawan($dept, 'Kepala Unit Uji')),
        ];

        foreach ($akunLain as $akun) {
            $this->actingAs($akun);
            $this->get(route('k3.pelanggaran.index'))->assertForbidden();
            $this->get(route('k3.pelanggaran.create'))->assertForbidden();
            $this->get(route('k3.rekap'))->assertForbidden();
            $this->post(route('k3.pelanggaran.store'), $this->isian())->assertForbidden();
        }
        $this->assertSame(0, PelanggaranKaryawan::count());
    }

    public function test_dashboard_dan_form_tidak_terbuka_untuk_tamu(): void
    {
        $this->get(route('k3.pelanggaran.index'))->assertRedirect(route('login'));
    }

    public function test_petugas_mencatat_pelanggaran_dan_nilai_kedisiplinan_berkurang(): void
    {
        $periode = $this->periodeBerjalan();

        $this->actingAs($this->petugas)
            ->post(route('k3.pelanggaran.store'), $this->isian('SP1'))
            ->assertRedirect(route('k3.pelanggaran.index'))
            ->assertSessionHas('sukses');

        $catatan = PelanggaranKaryawan::firstOrFail();
        $this->assertSame('K3', $catatan->sumber);
        $this->assertSame($this->petugas->id_pengguna, $catatan->id_pencatat);
        $this->assertSame($this->budi->id_karyawan, $catatan->id_karyawan);
        $this->assertNull($catatan->id_absensi);

        // pratinjau (sebelum dihitung) dan hasil hitung sama-sama memotong 10 poin SP1
        $pratinjau = collect(app(KpiService::class)->pratinjau($periode))
            ->first(fn ($b) => $b['karyawan']->id_karyawan === $this->budi->id_karyawan);
        $this->assertSame(10, $pratinjau['total']);
        $this->assertEquals(90.0, $pratinjau['nilai']);

        app(KpiService::class)->hitungTriwulan($periode->id_periode);
        $hasil = HasilKpi::where('id_karyawan', $this->budi->id_karyawan)->firstOrFail();
        $this->assertEquals(90.0, $hasil->nilai_triwulan);
        $this->assertSame(10, (int) $hasil->total_pengurang);

        // karyawan lain tidak terpengaruh
        $lain = HasilKpi::where('id_karyawan', $this->karyawanPetugas->id_karyawan)->firstOrFail();
        $this->assertEquals(100.0, $lain->nilai_triwulan);
    }

    public function test_menghitung_ulang_tidak_menghapus_catatan_k3(): void
    {
        $periode = $this->periodeBerjalan();
        $this->actingAs($this->petugas)->post(route('k3.pelanggaran.store'), $this->isian('PKK3'));

        app(KpiService::class)->hitungTriwulan($periode->id_periode);
        app(KpiService::class)->hitungTriwulan($periode->id_periode);

        $this->assertSame(1, PelanggaranKaryawan::where('sumber', 'K3')->count());
        $this->assertEquals(97.0, HasilKpi::where('id_karyawan', $this->budi->id_karyawan)->firstOrFail()->nilai_triwulan);
    }

    public function test_catatan_pada_periode_yang_sudah_dihitung_memberi_peringatan_hitung_ulang(): void
    {
        $periode = $this->periodeBerjalan();
        app(KpiService::class)->hitungTriwulan($periode->id_periode);

        $this->actingAs($this->petugas)
            ->post(route('k3.pelanggaran.store'), $this->isian('ST'))
            ->assertSessionHas('sukses')
            ->assertSessionHas('peringatan');
    }

    public function test_tidak_boleh_mencatat_untuk_diri_sendiri(): void
    {
        $this->actingAs($this->petugas)
            ->post(route('k3.pelanggaran.store'), $this->isian('SP1', ['id_karyawan' => $this->karyawanPetugas->id_karyawan]))
            ->assertSessionHasErrors('id_karyawan');

        $this->assertSame(0, PelanggaranKaryawan::count());
    }

    public function test_hanya_indikator_k3_dan_surat_peringatan_yang_diterima(): void
    {
        // TMK (terlambat) dihitung dari absensi, bukan dicatat manual oleh petugas K3
        $this->actingAs($this->petugas)
            ->post(route('k3.pelanggaran.store'), $this->isian('TMK'))
            ->assertSessionHasErrors('id_indikator');

        $this->indikator('SP2')->update(['status_indikator' => 'Nonaktif']);
        $this->post(route('k3.pelanggaran.store'), $this->isian('SP2'))->assertSessionHasErrors('id_indikator');

        $this->assertSame(0, PelanggaranKaryawan::count());
    }

    public function test_isian_wajib_dan_tanggal_tidak_boleh_di_masa_depan(): void
    {
        $this->actingAs($this->petugas);

        $this->post(route('k3.pelanggaran.store'), $this->isian('SP1', ['tanggal_pelanggaran' => now()->addDays(2)->toDateString()]))
            ->assertSessionHasErrors('tanggal_pelanggaran');
        $this->post(route('k3.pelanggaran.store'), $this->isian('SP1', ['keterangan' => '']))
            ->assertSessionHasErrors('keterangan');
        $this->post(route('k3.pelanggaran.store'), $this->isian('SP1', ['id_karyawan' => 'bukan-karyawan']))
            ->assertSessionHasErrors('id_karyawan');

        $this->assertSame(0, PelanggaranKaryawan::count());
    }

    public function test_periode_yang_sudah_divalidasi_mengunci_catatan(): void
    {
        $periode = $this->periodeBerjalan();
        app(KpiService::class)->hitungTriwulan($periode->id_periode);
        HasilKpi::where('id_karyawan', $this->budi->id_karyawan)->update(['status_validasi' => KpiService::VALIDASI_OK]);

        $this->actingAs($this->petugas)
            ->post(route('k3.pelanggaran.store'), $this->isian('SP1'))
            ->assertSessionHas('galat');
        $this->assertSame(0, PelanggaranKaryawan::count());

        // catatan lama pada periode yang kemudian divalidasi juga tidak bisa diubah/dihapus
        HasilKpi::where('id_karyawan', $this->budi->id_karyawan)->update(['status_validasi' => KpiService::VALIDASI_MENUNGGU]);
        $this->post(route('k3.pelanggaran.store'), $this->isian('ST'));
        $catatan = PelanggaranKaryawan::firstOrFail();
        HasilKpi::where('id_karyawan', $this->budi->id_karyawan)->update(['status_validasi' => KpiService::VALIDASI_OK]);

        $this->delete(route('k3.pelanggaran.destroy', $catatan))->assertSessionHas('galat');
        $this->put(route('k3.pelanggaran.update', $catatan), $this->isian('SP3'))->assertSessionHas('galat');
        $this->assertSame(1, PelanggaranKaryawan::count());
        $this->assertSame($this->indikator('ST')->id_indikator, $catatan->fresh()->id_indikator);

        $this->get(route('k3.pelanggaran.index'))->assertSee('Terkunci');
    }

    public function test_pencatat_dapat_mengubah_dan_menghapus_catatannya(): void
    {
        $this->periodeBerjalan();
        $this->actingAs($this->petugas)->post(route('k3.pelanggaran.store'), $this->isian('ST'));
        $catatan = PelanggaranKaryawan::firstOrFail();

        $this->get(route('k3.pelanggaran.edit', $catatan))->assertOk()->assertSee('Formulir Ubah Pelanggaran');

        $this->put(route('k3.pelanggaran.update', $catatan), $this->isian('SP2', ['keterangan' => 'Eskalasi dari teguran sebelumnya']))
            ->assertRedirect(route('k3.pelanggaran.index'))
            ->assertSessionHas('sukses');
        $catatan->refresh();
        $this->assertSame($this->indikator('SP2')->id_indikator, $catatan->id_indikator);
        $this->assertSame('Eskalasi dari teguran sebelumnya', $catatan->keterangan);
        $this->assertSame('K3', $catatan->sumber);

        $this->delete(route('k3.pelanggaran.destroy', $catatan))->assertRedirect(route('k3.pelanggaran.index'));
        $this->assertSame(0, PelanggaranKaryawan::count());
    }

    public function test_catatan_petugas_lain_dan_catatan_absensi_tidak_bisa_diubah(): void
    {
        $this->periodeBerjalan();
        $petugasLain = $this->akun(Pengguna::ROLE_PETUGAS_K3, $this->karyawan($this->dept(), 'Petugas Lain'), 'petugas_lain');
        $this->actingAs($petugasLain)->post(route('k3.pelanggaran.store'), $this->isian('ST'));
        $milikLain = PelanggaranKaryawan::firstOrFail();

        $this->actingAs($this->petugas);
        $this->get(route('k3.pelanggaran.edit', $milikLain))->assertForbidden();
        $this->put(route('k3.pelanggaran.update', $milikLain), $this->isian('SP3'))->assertForbidden();
        $this->delete(route('k3.pelanggaran.destroy', $milikLain))->assertForbidden();

        // catatan hasil sinkron absensi (sumber Absensi) juga di luar wewenang petugas K3
        $dariAbsensi = PelanggaranKaryawan::create([
            'id_karyawan' => $this->budi->id_karyawan,
            'id_indikator' => $this->indikator('TMK')->id_indikator,
            'id_pencatat' => $this->petugas->id_pengguna,
            'tanggal_pelanggaran' => now()->toDateString(),
            'sumber' => 'Absensi',
        ]);
        $this->delete(route('k3.pelanggaran.destroy', $dariAbsensi))->assertForbidden();

        $this->assertSame(2, PelanggaranKaryawan::count());
    }

    public function test_admin_dapat_membuat_akun_petugas_k3(): void
    {
        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji');
        $calon = $this->karyawan($this->dept(), 'Calon Petugas');

        $this->actingAs($admin)->get(route('admin.pengguna.create'))->assertOk()->assertSee('Petugas K3');

        $this->post(route('admin.pengguna.store'), [
            'peran' => Pengguna::ROLE_PETUGAS_K3,
            'id_karyawan' => $calon->id_karyawan,
            'username' => 'calon.k3',
            'password' => 'Rahasia123',
            'status_akun' => 'Aktif',
        ])->assertRedirect(route('admin.pengguna.index'));

        $this->assertDatabaseHas('pengguna', ['username' => 'calon.k3', 'role' => 'petugas_k3']);
    }

    public function test_pelanggaran_k3_muncul_di_halaman_penilaian_admin(): void
    {
        $periode = $this->periodeBerjalan();
        $this->actingAs($this->petugas)->post(route('k3.pelanggaran.store'), $this->isian('SP1'));

        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji');
        $this->actingAs($admin)
            ->get(route('admin.kpi.penilaian.index', ['periode' => $periode->id_periode]))
            ->assertOk()
            ->assertSee('Budi Operator');
    }
}
