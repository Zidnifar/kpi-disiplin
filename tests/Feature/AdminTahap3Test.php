<?php

namespace Tests\Feature;

use App\Models\Absensi;
use App\Models\JadwalShift;
use App\Models\KesalahanAbsensi;
use App\Models\KonfirmasiAbsensi;
use App\Models\Karyawan;
use App\Models\Pengguna;
use App\Models\ShiftKerja;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\MembuatData;
use Tests\TestCase;

class AdminTahap3Test extends TestCase
{
    use MembuatData, RefreshDatabase;

    private function admin(): Pengguna
    {
        return $this->akun(Pengguna::ROLE_ADMIN, null, 'admin_uji');
    }

    public function test_halaman_admin_tahap_3_terbuka(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        foreach (['admin.pengguna.index', 'admin.pengguna.create', 'admin.karyawan.index', 'admin.karyawan.create',
            'admin.shift.index', 'admin.shift.create', 'admin.absensi.index', 'admin.absensi.impor',
            'admin.verifikasi.index'] as $rute) {
            $this->get(route($rute))->assertOk();
        }
    }

    public function test_peran_lain_tidak_bisa_membuka_halaman_admin(): void
    {
        $k = $this->karyawan($this->dept());
        $this->actingAs($this->akun(Pengguna::ROLE_KARYAWAN, $k));

        $this->get(route('admin.pengguna.index'))->assertForbidden();
        $this->get(route('admin.absensi.index'))->assertForbidden();
        $this->post(route('admin.absensi.proses'), [])->assertForbidden();
    }

    public function test_tambah_karyawan_dan_pengguna(): void
    {
        $this->actingAs($this->admin());
        $dept = $this->dept();

        $this->post(route('admin.karyawan.store'), [
            'nip' => '12345', 'nama_karyawan' => 'Budi Santoso', 'jabatan' => 'Operator',
            'id_dept' => $dept->id_dept, 'status_karyawan' => 'Aktif',
        ])->assertRedirect(route('admin.karyawan.index'));
        $karyawan = Karyawan::where('nip', '12345')->firstOrFail();

        $this->post(route('admin.pengguna.store'), [
            'peran' => Pengguna::ROLE_KEPALA_UNIT, 'id_karyawan' => $karyawan->id_karyawan,
            'username' => 'budi', 'password' => 'Rahasia123', 'status_akun' => 'Aktif',
        ])->assertRedirect(route('admin.pengguna.index'));

        $this->assertDatabaseHas('pengguna', ['username' => 'budi', 'role' => 'kepala_unit']);
        $this->assertSame($karyawan->id_karyawan, $dept->fresh()->id_kepala_unit);
    }

    public function test_pengguna_non_admin_wajib_punya_karyawan_dan_password_kuat(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.pengguna.store'), [
            'peran' => Pengguna::ROLE_KARYAWAN, 'username' => 'tanpa_karyawan', 'password' => 'lemah', 'status_akun' => 'Aktif',
        ])->assertSessionHasErrors(['id_karyawan', 'password']);
    }

    public function test_admin_tidak_bisa_menonaktifkan_akunnya_sendiri(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);

        $this->put(route('admin.pengguna.update', $admin), [
            'peran' => Pengguna::ROLE_ADMIN, 'username' => 'admin_uji', 'status_akun' => 'Nonaktif',
        ])->assertSessionHas('galat');

        $this->assertSame('Aktif', $admin->fresh()->status_akun);
    }

    public function test_karyawan_nonaktif_menonaktifkan_akunnya(): void
    {
        $this->actingAs($this->admin());
        $dept = $this->dept();
        $k = $this->karyawan($dept);
        $akun = $this->akun(Pengguna::ROLE_KARYAWAN, $k);

        $this->put(route('admin.karyawan.update', $k), [
            'nip' => $k->nip, 'nama_karyawan' => $k->nama_karyawan, 'jabatan' => 'Operator',
            'id_dept' => $dept->id_dept, 'status_karyawan' => 'Nonaktif',
        ])->assertRedirect();

        $this->assertSame('Nonaktif', $akun->fresh()->status_akun);
    }

    public function test_tambah_dan_ubah_shift(): void
    {
        $this->actingAs($this->admin());

        $this->post(route('admin.shift.store'), [
            'kode_shift' => 'S', 'nama_shift' => 'Siang', 'jam_mulai' => '13:00', 'jam_selesai' => '21:00',
            'toleransi_menit' => 15, 'batas_pulang_awal_menit' => 60, 'status_shift' => 'Aktif',
        ])->assertRedirect(route('admin.shift.index'));

        $shift = ShiftKerja::where('kode_shift', 'S')->firstOrFail();
        $this->assertSame('13:00:00', $shift->jam_mulai);

        $this->put(route('admin.shift.update', $shift), [
            'kode_shift' => 'S', 'nama_shift' => 'Siang', 'jam_mulai' => '13:00', 'jam_selesai' => '21:00',
            'toleransi_menit' => 15, 'batas_pulang_awal_menit' => 60, 'status_shift' => 'Nonaktif',
        ])->assertRedirect();
        $this->assertSame('Nonaktif', $shift->fresh()->status_shift);
    }

    public function test_impor_dua_langkah_dari_csv(): void
    {
        Storage::fake('local');
        $this->actingAs($this->admin());
        $this->shiftPagi();
        $dept = $this->dept();
        $this->karyawan($dept, 'Andi Pratama', ['nip' => '001']);

        $csv = "nip,nama,waktu,shift\n"
            . "001,Andi Pratama,2026-10-01 07:55:00,P\n001,Andi Pratama,2026-10-01 17:05:00,P\n"
            . "001,Andi Pratama,2026-10-02 08:30:00,P\n001,Andi Pratama,2026-10-02 17:00:00,P\n";

        $respons = $this->post(route('admin.absensi.pratinjau'), [
            'periode' => '2026-10',
            'berkas' => UploadedFile::fake()->createWithContent('absen.csv', $csv),
        ])->assertOk()->assertSee('absen.csv');

        $this->assertSame(0, Absensi::count(), 'pratinjau tidak boleh menyimpan data');
        preg_match('/name="token" value="([^"]+)"/', $respons->getContent(), $cocok);
        $this->assertNotEmpty($cocok[1] ?? null);

        $this->post(route('admin.absensi.proses'), [
            'periode' => '2026-10', 'token' => html_entity_decode($cocok[1]), 'nama_file' => 'absen.csv',
        ])->assertRedirect();

        $this->assertSame(2, Absensi::count());
        $this->assertSame('Hadir', Absensi::whereDate('tanggal_absen', '2026-10-01')->firstOrFail()->status_kehadiran);
        $this->assertSame('Terlambat', Absensi::whereDate('tanggal_absen', '2026-10-02')->firstOrFail()->status_kehadiran);
        $this->assertTrue(JadwalShift::whereDate('tanggal_jadwal', '2026-10-01')->exists());
    }

    public function test_konfirmasi_admin_tidak_menghapus_jam_masuk_yang_sudah_tercatat(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $k = $this->karyawan($this->dept());
        $a = $this->absensi($k, $this->impor($admin), '2026-11-20', '07:38:00', null, 'Perlu Dicek');

        $this->put(route('admin.kesalahan.simpan', $a), [
            'status_kehadiran' => 'Hadir', 'catatan' => 'Lupa tap pulang',
        ])->assertRedirect(route('admin.absensi.index', ['bulan' => '2026-11']));

        $a->refresh();
        $this->assertSame('Hadir', $a->status_kehadiran);
        $this->assertSame('07:38:00', $a->jam_masuk);
        $this->assertSame('Selesai', KesalahanAbsensi::where('id_absensi', $a->id_absensi)->firstOrFail()->status_perbaikan);
    }

    public function test_impor_membaca_tanggal_dari_isi_file_dan_mengenali_shift_malam(): void
    {
        $this->actingAs($this->admin());
        $this->shiftPagi();
        ShiftKerja::create([
            'kode_shift' => 'M', 'nama_shift' => 'Malam', 'jam_mulai' => '20:00:00', 'jam_selesai' => '08:00:00',
            'toleransi_menit' => 0, 'batas_pulang_awal_menit' => 60,
        ]);
        $this->karyawan($this->dept(), 'Andi Pratama', ['nip' => '001']);

        $csv = "nip,nama,waktu,i/o\n"
            . "001,Andi Pratama,2026-11-20 19:38:00,1\n001,Andi Pratama,2026-11-21 08:15:00,2\n";

        $respons = $this->post(route('admin.absensi.pratinjau'), [
            'berkas' => UploadedFile::fake()->createWithContent('Nov_06.csv', $csv),
        ])->assertOk();
        preg_match('/name="token" value="([^"]+)"/', $respons->getContent(), $cocok);

        $this->post(route('admin.absensi.proses'), [
            'token' => html_entity_decode($cocok[1]), 'nama_file' => 'Nov_06.csv',
        ])->assertRedirect(route('admin.absensi.index', ['bulan' => '2026-11']));

        $a = Absensi::with('jadwal.shift')->firstOrFail();
        $this->assertSame('2026-11-20', $a->tanggal_absen->toDateString());
        $this->assertSame('Malam', $a->jadwal->shift->nama_shift);
    }

    public function test_filter_perlu_konfirmasi_di_rekap_absensi(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $dept = $this->dept();
        $perlu = $this->karyawan($dept, 'Karyawan Perlu');
        $normal = $this->karyawan($dept, 'Karyawan Normal');
        $impor = $this->impor($admin);
        $this->absensi($perlu, $impor, '2026-11-20', '07:52:00', null, 'Perlu Dicek');
        $this->absensi($normal, $impor, '2026-11-20', '07:50:00', '17:10:00', 'Hadir');

        $idPerlu = $this->get(route('admin.absensi.index', ['bulan' => '2026-11', 'konfirmasi' => 'perlu']))
            ->assertOk()->viewData('daftar')->getCollection()->pluck('id_karyawan')->all();
        $idTidak = $this->get(route('admin.absensi.index', ['bulan' => '2026-11', 'konfirmasi' => 'tidak']))
            ->assertOk()->viewData('daftar')->getCollection()->pluck('id_karyawan')->all();

        $this->assertSame([$perlu->id_karyawan], $idPerlu);
        $this->assertSame([$normal->id_karyawan], $idTidak);
    }

    public function test_file_tanpa_kolom_io_dibaca_dari_jam_dan_shift_malam_terdeteksi(): void
    {
        $this->actingAs($this->admin());
        $this->shiftPagi();
        ShiftKerja::create([
            'kode_shift' => 'M', 'nama_shift' => 'Malam', 'jam_mulai' => '20:00:00', 'jam_selesai' => '08:00:00',
            'toleransi_menit' => 0, 'batas_pulang_awal_menit' => 60,
        ]);
        $this->karyawan($this->dept(), 'Andi Pratama', ['nip' => '001']);

        $csv = "nip,nama,waktu\n"
            . "001,Andi Pratama,2026-11-20 19:38:00\n001,Andi Pratama,2026-11-21 08:15:00\n";

        $this->imporCsv($csv)->assertRedirect();

        $this->assertSame(1, Absensi::count());
        $a = Absensi::with('jadwal.shift')->firstOrFail();
        $this->assertSame('2026-11-20', $a->tanggal_absen->toDateString());
        $this->assertSame('19:38:00', $a->jam_masuk);
        $this->assertSame('08:15:00', $a->jam_pulang);
        $this->assertSame('Malam', $a->jadwal->shift->nama_shift);
    }

    public function test_kode_io_selain_1_dan_2_seperti_4_dan_10_dibaca_dari_urutan_jam(): void
    {
        $this->actingAs($this->admin());
        $this->shiftPagi();
        $dept = $this->dept();
        $this->karyawan($dept, 'Karyawan Empat', ['nip' => '001']);
        $this->karyawan($dept, 'Karyawan Sepuluh', ['nip' => '002']);

        $csv = "nip,nama,waktu,i/o\n"
            . "001,Karyawan Empat,2026-12-01 07:47:00,1\n001,Karyawan Empat,2026-12-01 17:01:00,4\n"
            . "002,Karyawan Sepuluh,2026-12-01 07:40:00,1\n002,Karyawan Sepuluh,2026-12-01 17:03:00,10\n";

        $this->imporCsv($csv)->assertRedirect();

        $this->assertSame(2, Absensi::count());
        $this->assertSame(0, Absensi::whereNull('jam_masuk')->orWhereNull('jam_pulang')->count());
        $this->assertSame(['17:01:00', '17:03:00'], Absensi::orderBy('jam_pulang')->pluck('jam_pulang')->all());
    }

    public function test_kode_io_yang_salah_catat_dikoreksi_dari_jarak_jam(): void
    {
        $this->actingAs($this->admin());
        $this->shiftPagi();
        $dept = $this->dept();
        $this->karyawan($dept, 'Karyawan Satu', ['nip' => '001']);
        $this->karyawan($dept, 'Karyawan Dua', ['nip' => '002']);

        // 001: pulang tercatat "masuk" (1 dan 1). 002: masuk tercatat "keluar" (2 dan 2).
        $csv = "nip,nama,waktu,i/o\n"
            . "001,Karyawan Satu,2026-11-23 07:37:00,1\n001,Karyawan Satu,2026-11-23 17:07:00,1\n"
            . "002,Karyawan Dua,2026-11-23 08:08:00,2\n002,Karyawan Dua,2026-11-23 17:22:00,2\n";

        $this->imporCsv($csv)->assertRedirect();

        $this->assertSame(2, Absensi::count());
        $this->assertSame(['07:37:00', '08:08:00'], Absensi::orderBy('jam_masuk')->pluck('jam_masuk')->all());
        $this->assertSame(['17:07:00', '17:22:00'], Absensi::orderBy('jam_pulang')->pluck('jam_pulang')->all());
    }

    public function test_karyawan_tanpa_absen_sama_sekali_tetap_muncul_dan_butuh_konfirmasi(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-03 09:00:00');
        $this->actingAs($this->admin());
        $this->shiftPagi();
        $dept = $this->dept();
        $this->karyawan($dept, 'Hadir Satu', ['nip' => '001']);
        $this->karyawan($dept, 'Hadir Dua', ['nip' => '002']);
        $sakit = $this->karyawan($dept, 'Tidak Absen', ['nip' => '003']);

        $csv = "nip,nama,waktu,i/o\n"
            . "001,Hadir Satu,2026-11-20 07:55:00,1\n001,Hadir Satu,2026-11-20 17:05:00,2\n"
            . "002,Hadir Dua,2026-11-20 07:50:00,1\n002,Hadir Dua,2026-11-20 17:10:00,2\n";

        $this->imporCsv($csv)->assertRedirect();

        $baris = Absensi::where('id_karyawan', $sakit->id_karyawan)->firstOrFail();
        $this->assertSame('2026-11-20', $baris->tanggal_absen->toDateString());
        $this->assertSame('Perlu Dicek', $baris->status_kehadiran);
        $this->assertNull($baris->jam_masuk);
        $this->assertNull($baris->jam_pulang);

        // muncul di filter "perlu konfirmasi" dan bisa dikonfirmasi (mis. sakit dengan SKD)
        $idPerlu = $this->get(route('admin.absensi.index', ['bulan' => '2026-11', 'konfirmasi' => 'perlu']))
            ->assertOk()->viewData('daftar')->getCollection()->pluck('id_karyawan')->all();
        $this->assertSame([$sakit->id_karyawan], $idPerlu);

        $this->put(route('admin.kesalahan.simpan', $baris), [
            'status_kehadiran' => 'Sakit dengan SKD', 'catatan' => 'Surat dokter diterima',
        ])->assertRedirect();
        $this->assertSame('Sakit dengan SKD', $baris->fresh()->status_kehadiran);

        // impor ulang tidak menimpa konfirmasi admin dan tidak menggandakan data
        $this->imporCsv($csv)->assertRedirect();
        $this->assertSame(3, Absensi::count());
        $this->assertSame('Sakit dengan SKD', $baris->fresh()->status_kehadiran);

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_tanggal_dengan_sedikit_data_dianggap_hari_libur_dan_tidak_ditandai(): void
    {
        \Illuminate\Support\Carbon::setTestNow('2026-12-03 09:00:00');
        $this->actingAs($this->admin());
        $this->shiftPagi();
        $dept = $this->dept();
        $this->karyawan($dept, 'Piket', ['nip' => '001']);
        foreach (['002', '003', '004', '005'] as $nip) {
            $this->karyawan($dept, 'Libur ' . $nip, ['nip' => $nip]);
        }

        $csv = "nip,nama,waktu,i/o\n"
            . "001,Piket,2026-11-22 07:55:00,1\n001,Piket,2026-11-22 17:05:00,2\n";

        $this->imporCsv($csv)->assertRedirect();

        $this->assertSame(1, Absensi::count());

        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_hapus_satu_data_dan_bersihkan_periode(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $dept = $this->dept();
        $impor = $this->impor($admin);
        $a = $this->karyawan($dept, 'Karyawan A');
        $b = $this->karyawan($dept, 'Karyawan B');
        $satu = $this->absensi($a, $impor, '2026-11-20', '07:50:00', '17:00:00', 'Hadir');
        $this->absensi($b, $impor, '2026-11-21', '07:50:00', null, 'Perlu Dicek');
        $desember = $this->absensi($a, $impor, '2026-12-01', '07:50:00', '17:00:00', 'Hadir');

        $this->delete(route('admin.absensi.hapus', $satu))->assertRedirect();
        $this->assertSame(2, Absensi::count());

        $this->delete(route('admin.absensi.bersihkan'), ['bulan' => '2026-11'])->assertRedirect();
        $this->assertSame([$desember->id_absensi], Absensi::pluck('id_absensi')->all());
    }

    public function test_filter_rekap_absensi_per_rentang_tanggal(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $dept = $this->dept();
        $impor = $this->impor($admin);
        $a = $this->karyawan($dept, 'Karyawan A');
        $b = $this->karyawan($dept, 'Karyawan B');
        $this->absensi($a, $impor, '2026-11-20', '07:50:00', '17:00:00', 'Hadir');
        $this->absensi($b, $impor, '2026-11-25', '07:50:00', '17:00:00', 'Hadir');

        $ambil = fn (array $q) => $this->get(route('admin.absensi.index', $q))->assertOk()
            ->viewData('daftar')->getCollection()->pluck('id_karyawan')->all();

        $this->assertCount(2, $ambil(['bulan' => '2026-11']));
        $this->assertSame([$a->id_karyawan], $ambil(['dari' => '2026-11-20', 'sampai' => '2026-11-21']));
        $this->assertSame([$b->id_karyawan], $ambil(['dari' => '2026-11-24']));
    }

    private function imporCsv(string $csv)
    {
        $respons = $this->post(route('admin.absensi.pratinjau'), [
            'berkas' => UploadedFile::fake()->createWithContent('absen.csv', $csv),
        ])->assertOk();
        preg_match('/name="token" value="([^"]+)"/', $respons->getContent(), $cocok);

        return $this->post(route('admin.absensi.proses'), [
            'token' => html_entity_decode($cocok[1]), 'nama_file' => 'absen.csv',
        ]);
    }

    public function test_token_impor_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->admin());

        // token berisi isi file ber-base64; nilai yang bukan base64 (termasuk upaya path traversal) ditolak
        $this->post(route('admin.absensi.proses'), [
            'periode' => '2026-10', 'token' => '../../.env', 'nama_file' => 'x.csv',
        ])->assertRedirect(route('admin.absensi.impor'))->assertSessionHas('galat');

        $this->assertSame(0, Absensi::count());
    }

    public function test_admin_menetapkan_status_dan_kesalahan_selesai(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $k = $this->karyawan($this->dept());
        $a = $this->absensi($k, $this->impor($admin), '2026-10-05', '08:00:00', null, 'Perlu Dicek');
        $this->kesalahan($a);

        $this->put(route('admin.kesalahan.simpan', $a), [
            'status_kehadiran' => 'Hadir', 'jam_masuk' => '08:00', 'jam_pulang' => '17:00', 'catatan' => 'Mesin error',
        ])->assertRedirect();

        $this->assertSame('Hadir', $a->fresh()->status_kehadiran);
        $this->assertSame('Selesai', KesalahanAbsensi::where('id_absensi', $a->id_absensi)->first()->status_perbaikan);
    }

    public function test_alur_konfirmasi_karyawan_sampai_diverifikasi_admin(): void
    {
        $admin = $this->admin();
        $dept = $this->dept();
        $this->shiftPagi();
        $k = $this->karyawan($dept);
        $akunKaryawan = $this->akun(Pengguna::ROLE_KARYAWAN, $k);
        $a = $this->absensi($k, $this->impor($admin), '2026-10-05', '07:58:00', null, 'Perlu Dicek');
        // Data uji harus memiliki jadwal shift eksplisit; layanan verifikasi tidak boleh menebak shift.
        $jadwal = JadwalShift::create([
            'id_karyawan' => $k->id_karyawan,
            'tanggal_jadwal' => '2026-10-05',
            'id_shift' => $this->shiftPagi()->id_shift,
        ]);
        $a->update(['id_jadwal' => $jadwal->id_jadwal]);
        $this->kesalahan($a);

        // karyawan mengirim koreksi jam pulang
        $this->actingAs($akunKaryawan)
            ->post(route('saya.konfirmasi.kirim', $a), [
                'jawaban' => 'Koreksi', 'jam_pulang_koreksi' => '17:02', 'alasan' => 'Lupa scan pulang',
            ])->assertRedirect(route('saya.konfirmasi'));
        $this->assertDatabaseHas('konfirmasi_absensi', ['id_absensi' => $a->id_absensi, 'status_konfir' => 'Menunggu verifikasi']);

        // konfirmasi kedua ditolak karena sudah ada
        $this->post(route('saya.konfirmasi.kirim', $a), ['jawaban' => 'Benar'])->assertRedirect(route('saya.konfirmasi'));

        // admin memverifikasi
        $konfir = KonfirmasiAbsensi::where('id_absensi', $a->id_absensi)->firstOrFail();
        $this->actingAs($admin)
            ->post(route('admin.verifikasi.verifikasi', $konfir), ['catatan_verifikasi' => 'OK'])
            ->assertRedirect(route('admin.verifikasi.index'));

        $a->refresh();
        $this->assertSame('17:02:00', $a->jam_pulang);
        $this->assertSame('Hadir', $a->status_kehadiran);
        $this->assertSame('Terverifikasi', $konfir->fresh()->status_konfir);
        $this->assertSame('Selesai', KesalahanAbsensi::where('id_absensi', $a->id_absensi)->first()->status_perbaikan);
    }

    public function test_penolakan_konfirmasi_wajib_catatan_dan_boleh_dikirim_ulang(): void
    {
        $admin = $this->admin();
        $k = $this->karyawan($this->dept());
        $akunKaryawan = $this->akun(Pengguna::ROLE_KARYAWAN, $k);
        $a = $this->absensi($k, $this->impor($admin), '2026-10-06', null, null, 'Perlu Dicek');
        $this->kesalahan($a, 'Jam masuk kosong');

        $this->actingAs($akunKaryawan)->post(route('saya.konfirmasi.kirim', $a), ['jawaban' => 'Benar']);
        $konfir = KonfirmasiAbsensi::where('id_absensi', $a->id_absensi)->firstOrFail();

        $this->actingAs($admin)->post(route('admin.verifikasi.tolak', $konfir), [])->assertSessionHasErrors('catatan_verifikasi');
        $this->post(route('admin.verifikasi.tolak', $konfir), ['catatan_verifikasi' => 'Bukti kurang'])->assertRedirect();
        $this->assertSame('Ditolak', $konfir->fresh()->status_konfir);

        // karyawan dapat mengirim ulang
        $this->actingAs($akunKaryawan)->post(route('saya.konfirmasi.kirim', $a), [
            'jawaban' => 'Koreksi', 'jam_masuk_koreksi' => '08:00', 'jam_pulang_koreksi' => '17:00', 'alasan' => 'Ada surat tugas',
        ])->assertRedirect(route('saya.konfirmasi'));
        $this->assertSame('Menunggu verifikasi', $konfir->fresh()->status_konfir);
    }

    public function test_karyawan_tidak_bisa_mengonfirmasi_absensi_orang_lain(): void
    {
        $admin = $this->admin();
        $dept = $this->dept();
        $saya = $this->karyawan($dept, 'Saya');
        $lain = $this->karyawan($dept, 'Orang Lain');
        $a = $this->absensi($lain, $this->impor($admin), '2026-10-07', null, null, 'Perlu Dicek');
        $this->kesalahan($a);

        $this->actingAs($this->akun(Pengguna::ROLE_KARYAWAN, $saya))
            ->get(route('saya.konfirmasi.form', $a))->assertNotFound();
    }
}
