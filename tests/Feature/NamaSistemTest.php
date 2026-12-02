<?php

namespace Tests\Feature;

use App\Models\Pengguna;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

/** Nama sistem ditulis di config/sistem.php dan dipakai login, sidebar, judul tab, dan halaman cetak. */
class NamaSistemTest extends TestCase
{
    use MembuatData, RefreshDatabase;

    private const NAMA_LAMA = 'KPI Kedisiplinan';

    public function test_konfigurasi_nama_sistem_terisi(): void
    {
        $this->assertNotSame('', trim(config('sistem.nama')));
        $this->assertSame('Sistem KPI Kedisiplinan', config('sistem.nama_panjang'));
        $this->assertSame(2, mb_strlen(config('sistem.inisial')));
        // nama baru adalah singkatan, bukan lagi nama lama
        $this->assertNotSame(self::NAMA_LAMA, config('sistem.nama'));
    }

    public function test_halaman_login_memakai_nama_baru(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringContainsString('<title>Masuk · ' . config('sistem.nama') . '</title>', $html);
        $this->assertStringContainsString('<h1>' . config('sistem.nama') . '</h1>', $html);
        $this->assertStringContainsString('<p>' . config('sistem.nama_panjang') . '</p>', $html);
        $this->assertStringNotContainsString('· ' . self::NAMA_LAMA, $html);
        $this->assertStringNotContainsString('<h1>' . self::NAMA_LAMA . '</h1>', $html);
    }

    public function test_login_punya_hiasan_latar_yang_tidak_mengganggu_formulir(): void
    {
        $html = $this->get(route('login'))->getContent();

        // hiasan bersifat dekoratif: disembunyikan dari pembaca layar dan tidak menangkap klik
        $this->assertStringContainsString('class="bg-dekor" aria-hidden="true"', $html);
        $this->assertStringContainsString('pointer-events: none', $html);
        // formulir tetap ada dan berada di atas hiasan
        $this->assertStringContainsString('id="form-login"', $html);
        $this->assertMatchesRegularExpression('/\.login-wrapper\s*\{[^}]*z-index:\s*1/s', $html);
    }

    public function test_sidebar_dan_judul_tab_memakai_nama_baru(): void
    {
        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji');

        $html = $this->actingAs($admin)->get(route('dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString(' · ' . config('sistem.nama') . '</title>', $html);
        $this->assertStringContainsString('<strong>' . config('sistem.nama') . '</strong>', $html);
        $this->assertStringContainsString('title="' . config('sistem.nama_panjang') . '"', $html);
        $this->assertStringContainsString("textContent='" . config('sistem.inisial') . "'", $html);
        $this->assertStringNotContainsString('· ' . self::NAMA_LAMA, $html);
        $this->assertStringNotContainsString('<strong>' . self::NAMA_LAMA . '</strong>', $html);
    }

    public function test_halaman_cetak_laporan_memakai_nama_baru_di_judul(): void
    {
        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji');

        $html = $this->actingAs($admin)->get(route('admin.laporan.cetak'))->assertOk()->getContent();

        $this->assertStringContainsString(' · ' . config('sistem.nama') . '</title>', $html);
        $this->assertStringNotContainsString('· ' . self::NAMA_LAMA, $html);
    }

    public function test_nama_dapat_diganti_hanya_lewat_config(): void
    {
        config(['sistem.nama' => 'NAMAUJI', 'sistem.nama_panjang' => 'Nama Panjang Uji', 'sistem.inisial' => 'NU']);

        $html = $this->get(route('login'))->getContent();
        $this->assertStringContainsString('<title>Masuk · NAMAUJI</title>', $html);
        $this->assertStringContainsString('<h1>NAMAUJI</h1>', $html);
        $this->assertStringContainsString('<p>Nama Panjang Uji</p>', $html);

        $admin = $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji');
        $this->actingAs($admin)->get(route('dashboard'))->assertSee('NAMAUJI', false);
    }
}
