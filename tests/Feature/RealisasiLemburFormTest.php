<?php

namespace Tests\Feature;

use App\Models\Departemen;
use App\Models\DetailLembur;
use App\Models\Karyawan;
use App\Models\Pengguna;
use App\Models\RencanaLembur;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class RealisasiLemburFormTest extends TestCase
{
    use MembuatData, RefreshDatabase;

    private Departemen $dept;
    private Pengguna $kepalaUnit;
    private RencanaLembur $rencana;
    /** @var array<int,DetailLembur> */
    private array $detail = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->dept = $this->dept('Formalin');
        $kepala = $this->karyawan($this->dept, 'Rudi Kepala');
        $this->kepalaUnit = $this->akun(Pengguna::ROLE_KEPALA_UNIT, $kepala);

        $this->rencana = RencanaLembur::create([
            'id_dept' => $this->dept->id_dept,
            'id_pengaju' => $kepala->id_karyawan,
            'no_pengajuan' => 'LB-2026-011',
            'tanggal_lembur' => '2026-10-17',
            'jam_mulai' => '17:00:00',
            'jam_selesai' => '21:00:00',
            'uraian_pekerjaan' => 'Pengisian tangki formalin',
            'alasan_lembur' => 'Target produksi',
            'status_rencana' => RencanaLembur::DISETUJUI,
        ]);

        foreach (['Andi Pratama', 'Budi Santoso'] as $nama) {
            $this->detail[$nama] = DetailLembur::create([
                'id_rencana' => $this->rencana->id_rencana,
                'id_karyawan' => $this->karyawan($this->dept, $nama)->id_karyawan,
                'jam_rencana' => 4.0,
            ]);
        }
    }

    /** @return array<string,mixed> */
    private function isian(string $mulai = '17:00', string $selesai = '21:00', array $tambahan = []): array
    {
        $baris = [];
        foreach ($this->detail as $d) {
            $baris[$d->id_detail_lembur] = ['jam_mulai_real' => $mulai, 'jam_selesai_real' => $selesai, 'catatan_realisasi' => 'Sesuai rencana'];
        }

        return array_merge(['baris' => $baris], $tambahan);
    }

    public function test_form_menampilkan_ringkasan_rencana_dan_isian_awal(): void
    {
        $this->actingAs($this->kepalaUnit)
            ->get(route('unit.realisasi.edit', $this->rencana))
            ->assertOk()
            ->assertSee('Formulir Realisasi Lembur')
            ->assertSee('Isi Realisasi · LB-2026-011', false)
            ->assertSee('17:00 – 21:00', false)
            ->assertSee('8 jam')                        // total rencana: 2 karyawan x 4 jam
            ->assertSee('Andi Pratama')
            ->assertSee('Budi Santoso')
            ->assertSee('Catatan Realisasi')
            ->assertSee('Simpan Realisasi');
    }

    public function test_jam_dan_keterangan_awal_mengikuti_rencana(): void
    {
        $html = $this->actingAs($this->kepalaUnit)->get(route('unit.realisasi.edit', $this->rencana))->getContent();

        // dua karyawan: jam bawaan = jam rencana, total 4 jam, keterangan bawaan "Sesuai rencana"
        $this->assertSame(2, substr_count($html, 'value="17:00"'));
        $this->assertSame(2, substr_count($html, 'value="21:00"'));
        $this->assertSame(2, substr_count($html, 'value="Sesuai rencana"'));
        $this->assertSame(2, substr_count($html, '<span data-total>4 jam</span>'));
    }

    public function test_menyimpan_realisasi_beserta_catatan_umum(): void
    {
        $detail = $this->detail['Andi Pratama'];

        $this->actingAs($this->kepalaUnit)
            ->put(route('unit.realisasi.update', $this->rencana), $this->isian('17:00', '21:30', [
                'catatan_realisasi_umum' => '  Molor 30 menit karena menunggu bahan baku  ',
            ]))
            ->assertRedirect(route('unit.realisasi.index'))
            ->assertSessionHas('sukses');

        $rencana = $this->rencana->fresh();
        $this->assertSame(RencanaLembur::SELESAI, $rencana->status_rencana);
        $this->assertSame('Molor 30 menit karena menunggu bahan baku', $rencana->catatan_realisasi);
        $this->assertSame(4.5, (float) $detail->fresh()->total_jam);
        $this->assertSame('Sesuai rencana', $detail->fresh()->catatan_realisasi);
    }

    public function test_catatan_umum_boleh_kosong(): void
    {
        $this->actingAs($this->kepalaUnit)
            ->put(route('unit.realisasi.update', $this->rencana), $this->isian(tambahan: ['catatan_realisasi_umum' => '']))
            ->assertRedirect(route('unit.realisasi.index'));

        $this->assertNull($this->rencana->fresh()->catatan_realisasi);
    }

    public function test_catatan_umum_yang_tersimpan_tampil_lagi_di_form(): void
    {
        $this->rencana->update(['catatan_realisasi' => 'Catatan lama dari kepala unit']);

        $this->actingAs($this->kepalaUnit)
            ->get(route('unit.realisasi.edit', $this->rencana))
            ->assertOk()
            ->assertSee('Catatan lama dari kepala unit');
    }

    public function test_galat_validasi_tampil_sekali_dan_isian_dipertahankan(): void
    {
        $data = $this->isian('17:00', '21:00', ['catatan_realisasi_umum' => 'Catatan yang diketik']);
        foreach ($data['baris'] as $id => $baris) {
            $data['baris'][$id]['jam_mulai_real'] = '';   // dua baris sama-sama kosong
        }

        // meniru browser: kirim form, lalu ikuti redirect kembali ke form
        $html = $this->actingAs($this->kepalaUnit)
            ->followingRedirects()
            ->from(route('unit.realisasi.edit', $this->rencana))
            ->put(route('unit.realisasi.update', $this->rencana), $data)
            ->assertOk()
            ->getContent();

        $this->assertSame(RencanaLembur::DISETUJUI, $this->rencana->fresh()->status_rencana);
        $this->assertSame(1, substr_count($html, 'Isi jam mulai untuk semua karyawan.'));
        $this->assertStringContainsString('Catatan yang diketik', $html);
        $this->assertStringContainsString('rl-isi-invalid', $html);
    }

    public function test_catatan_umum_terlalu_panjang_ditolak(): void
    {
        $this->actingAs($this->kepalaUnit)
            ->put(route('unit.realisasi.update', $this->rencana), $this->isian(tambahan: ['catatan_realisasi_umum' => str_repeat('a', 1001)]))
            ->assertSessionHasErrors('catatan_realisasi_umum');

        $this->assertSame(RencanaLembur::DISETUJUI, $this->rencana->fresh()->status_rencana);
    }

    public function test_peran_lain_dan_rencana_yang_belum_disetujui_tidak_bisa_diisi(): void
    {
        $karyawan = $this->akun(Pengguna::ROLE_KARYAWAN, $this->karyawan($this->dept, 'Orang Biasa'));
        $this->actingAs($karyawan)->get(route('unit.realisasi.edit', $this->rencana))->assertForbidden();

        $this->rencana->update(['status_rencana' => RencanaLembur::MENUNGGU_GM]);
        $this->actingAs($this->kepalaUnit)->get(route('unit.realisasi.edit', $this->rencana))->assertNotFound();
    }
}
