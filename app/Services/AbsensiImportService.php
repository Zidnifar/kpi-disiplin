<?php

namespace App\Services;

use App\Domain\Attendance\AttendanceRules;
use App\Models\Absensi;
use App\Models\ImporAbsensi;
use App\Models\JadwalShift;
use App\Models\Karyawan;
use App\Models\KesalahanAbsensi;
use App\Models\ShiftKerja;
use Carbon\Carbon;
use DateTimeInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Impor absensi */
class AbsensiImportService
{
    private const ALIAS_NIP = ['nip', 'no id', 'no. id', 'nomor'];
    private const ALIAS_PIN = ['pin', 'id'];
    private const ALIAS_NAMA = ['nama', 'name', 'nama karyawan'];
    private const ALIAS_WAKTU = ['waktu', 'tanggal/waktu', 'tanggal waktu', 'datetime', 'waktu scan', 'tanggal scan', 'scan'];
    private const ALIAS_TANGGAL = ['tanggal', 'date', 'tgl'];
    private const ALIAS_JAM = ['jam', 'time', 'jam scan'];
    private const ALIAS_SHIFT = ['shift', 'kode shift', 'nama shift', 'jadwal'];
    private const ALIAS_IO = ['i/o', 'io', 'in/out', 'masuk/keluar'];

    /** Batas tap ganda (menit) */
    private const MIN_JARAK_SCAN_MENIT = 60;

    /** Durasi sesi maksimal (menit) */
    private const MAKS_DURASI_SESI_MENIT = 18 * 60;
    private const MIN_DURASI_WAJAR_MENIT = 4 * 60;
    private const HARI_KERJA_MIN_PERSEN = 30;

    /** Durasi kerja minimal (menit) */
    private const MIN_DURASI_KERJA_MENIT = 120;

    /** Toleransi pulang terhadap jam selesai shift (menit) */
    private const TOLERANSI_PULANG_MENIT = 6 * 60;

    public const STATUS_DIPROSES = 'Diproses';
    public const STATUS_SELESAI = 'Selesai';
    public const STATUS_PERINGATAN = 'Selesai dengan peringatan';

    /**
     * Tanggal absensi selalu dibaca dari isi file (kolom waktu/tanggal), bukan dari nama file.
     * Bila $periode (YYYY-MM) kosong, rentang impor ditentukan otomatis dari tanggal paling awal
     * dan paling akhir di dalam file.
     */
    public function import(string $path, ?string $periode, string $idPengguna, string $namaFile): array
    {
        $baris = $this->bacaBaris($path);
        $tanggalScan = array_map(fn (array $b) => $b['waktu']->toDateString(), $baris);
        if ($tanggalScan === []) {
            throw new InvalidArgumentException('Tidak ada baris scan yang terbaca di file.');
        }

        if ($periode === null || $periode === '') {
            $awal = Carbon::parse(min($tanggalScan))->startOfMonth();
            $akhir = Carbon::parse(max($tanggalScan))->endOfMonth();
            $periode = $awal->format('Y-m');
        } else {
            if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
                throw new InvalidArgumentException('Periode harus berformat YYYY-MM.');
            }

            $awal = Carbon::parse($periode . '-01')->startOfMonth();
            $akhir = $awal->copy()->endOfMonth();
            $pesanPeriode = $this->pesanPeriodeTidakSesuai(min($tanggalScan), max($tanggalScan), $periode);
            if ($pesanPeriode !== null) {
                throw new InvalidArgumentException($pesanPeriode);
            }
        }

        return DB::transaction(function () use ($baris, $awal, $akhir, $periode, $idPengguna, $namaFile) {
            $impor = ImporAbsensi::create([
                'id_pengguna' => $idPengguna,
                'nama_file' => mb_substr($namaFile, 0, 100),
                'periode_impor' => $periode,
                'jumlah_baris' => count($baris),
                'status_impor' => self::STATUS_DIPROSES,
            ]);

            $ringkasan = $this->proses($baris, $awal, $akhir, $impor);
            $impor->update([
                'status_impor' => $ringkasan['tidak_cocok'] === [] ? self::STATUS_SELESAI : self::STATUS_PERINGATAN,
            ]);

            return ['id_impor' => $impor->id_impor, 'periode' => $periode] + $ringkasan;
        });
    }

    /** Pratinjau impor */
    public function pratinjau(string $path, int $jumlah = 5): array
    {
        $baris = $this->bacaBaris($path);
        $adaIo = $this->adaKolomIo($baris);
        $semuaShift = ShiftKerja::where('status_shift', 'Aktif')->get();

        $perOrang = [];
        foreach ($baris as $b) {
            $kunciOrang = $b['pin'] !== ''
                ? 'pin:' . $b['pin']
                : ($b['kunci'] !== '' ? 'nip:' . $this->normNip($b['kunci']) : 'nama:' . $this->normNama($b['nama']));
            $perOrang[$kunciOrang][] = $b;
        }

        $contoh = [];
        foreach ($perOrang as $scan) {
            usort($scan, fn (array $a, array $b) => $a['waktu']->timestamp <=> $b['waktu']->timestamp);
            $daftarSesi = $adaIo ? $this->susunSesi($scan) : $this->susunSesiDariJam($scan);
            $pertama = $scan[0];

            foreach ($daftarSesi as $sesi) {
                [$shift, $tanggal] = $this->dugaShiftSesi($sesi, $semuaShift);
                $jamMasuk = $sesi['masuk']?->format('H:i') ?? '—';
                $contoh[] = [
                    'nip' => $pertama['kunci'] !== '' ? $pertama['kunci'] : '—',
                    'nama' => $pertama['nama'],
                    'tanggal' => $tanggal->translatedFormat('d M Y'),
                    'shift' => $pertama['shift'] !== '' ? $pertama['shift'] : ($shift?->nama_shift ?? '—'),
                    'jam' => $jamMasuk,
                    'masuk' => $jamMasuk,
                    'pulang' => $sesi['pulang']?->format('H:i') ?? '—',
                ];
            }
        }

        $tanggalScan = array_map(fn (array $b) => $b['waktu']->toDateString(), $baris);

        return [
            'total' => count($baris),
            'contoh' => array_slice($contoh, 0, $jumlah),
            'tanggal_awal' => $tanggalScan === [] ? null : min($tanggalScan),
            'tanggal_akhir' => $tanggalScan === [] ? null : max($tanggalScan),
        ];
    }

    /** Pesan galat bila tanggal file tidak ada di periode yang dipilih */
    public function pesanPeriodeTidakSesuai(?string $tanggalAwal, ?string $tanggalAkhir, string $periode): ?string
    {
        if ($tanggalAwal === null || $tanggalAkhir === null) {
            return 'Tidak ada baris scan yang terbaca di file.';
        }

        $awalPeriode = Carbon::parse($periode . '-01')->startOfMonth();
        $akhirPeriode = $awalPeriode->copy()->endOfMonth()->addDay();

        if ($tanggalAkhir >= $awalPeriode->toDateString() && $tanggalAwal <= $akhirPeriode->toDateString()) {
            return null;
        }

        $awal = Carbon::parse($tanggalAwal);
        $akhir = Carbon::parse($tanggalAkhir);
        $rentang = $tanggalAwal === $tanggalAkhir
            ? $awal->translatedFormat('d M Y')
            : $awal->translatedFormat('d M Y') . ' sampai ' . $akhir->translatedFormat('d M Y');

        return sprintf(
            'File berisi data tanggal %s, tetapi periode yang dipilih %s. Pilih periode %s.',
            $rentang,
            $awalPeriode->translatedFormat('F Y'),
            $awal->translatedFormat('F Y')
        );
    }

    private function proses(array $baris, Carbon $awal, Carbon $akhir, ImporAbsensi $impor): array
    {
        $peta = $this->petaKaryawan();

        $semuaShift = ShiftKerja::where('status_shift', 'Aktif')->get();
        $petaShift = [];
        foreach ($semuaShift as $sk) {
            $petaShift[mb_strtolower(trim($sk->kode_shift))] = $sk;
            $petaShift[mb_strtolower(trim($sk->nama_shift))] = $sk;
        }

        $jadwal = JadwalShift::with('shift')
            ->whereBetween('tanggal_jadwal', [$awal->copy()->subDay()->toDateString(), $akhir->toDateString()])
            ->get()
            ->keyBy(fn (JadwalShift $j) => $j->id_karyawan . '|' . $j->tanggal_jadwal->toDateString());

        $ringkasan = [
            'total_baris' => count($baris),
            'baris_di_luar_periode' => 0,
            'absensi_dibuat' => 0,
            'absensi_diperbarui' => 0,
            'dilewati_sudah_dikonfirmasi' => 0,
            'kesalahan_dicatat' => 0,
            'jadwal_dibuat' => 0,
            'tidak_cocok' => [],
        ];


        $batasScan = $akhir->copy()->addDay()->endOfDay();

        $scanPerKaryawan = [];
        foreach ($baris as $b) {
            if ($b['waktu']->lt($awal) || $b['waktu']->gt($batasScan)) {
                $ringkasan['baris_di_luar_periode']++;
                continue;
            }
            $karyawan = $this->cocokkanKaryawan($b, $peta);
            if ($karyawan === null) {
                $label = $b['kunci'] !== '' ? $b['kunci'] : ($b['pin'] !== '' ? 'PIN ' . $b['pin'] : '-');
                $ringkasan['tidak_cocok'][$label . ' / ' . $b['nama']] = true;
                continue;
            }
            $scanPerKaryawan[$karyawan->id_karyawan][] = $b;
        }
        $ringkasan['tidak_cocok'] = array_keys($ringkasan['tidak_cocok']);

        $adaIo = $this->adaKolomIo($baris);
        $perHari = [];
        foreach ($scanPerKaryawan as $idKaryawan => $scan) {
            usort($scan, fn (array $a, array $b) => $a['waktu']->timestamp <=> $b['waktu']->timestamp);
            $daftarSesi = $adaIo ? $this->susunSesi($scan) : $this->susunSesiDariJam($scan);

            foreach ($daftarSesi as $sesi) {
                [$shiftDugaan, $tanggalDugaan] = $this->dugaShiftSesi($sesi, $semuaShift);

                $jadwalHari = $sesi['masuk'] !== null
                    ? $jadwal->get($idKaryawan . '|' . $sesi['masuk']->toDateString())
                    : $this->cariJadwalUntukPulang($idKaryawan, $sesi['pulang'], $jadwal);

                $tanggal = $jadwalHari !== null
                    ? $jadwalHari->tanggal_jadwal->toDateString()
                    : $tanggalDugaan->toDateString();

                if ($tanggal < $awal->toDateString() || $tanggal > $akhir->toDateString()) {
                    $ringkasan['baris_di_luar_periode']++;
                    continue;
                }

                $kunci = $idKaryawan . '|' . $tanggal;
                $perHari[$kunci]['id_karyawan'] = $idKaryawan;
                $perHari[$kunci]['tanggal'] = $tanggal;
                $perHari[$kunci]['jadwal'] = $jadwalHari;
                $perHari[$kunci]['shift_dugaan'] = $perHari[$kunci]['shift_dugaan'] ?? $shiftDugaan;
                $perHari[$kunci]['sesi'][] = $sesi;
            }
        }

        $diproses = [];
        foreach ($perHari as $kunci => $hari) {
            $idKaryawan = $hari['id_karyawan'];
            $tanggal = $hari['tanggal'];
            $diproses[$kunci] = true;

            $gabungan = $this->gabungkanSesi($hari['sesi']);
            $masuk = $gabungan['masuk'];
            $pulang = $gabungan['pulang'];

            $jadwalHari = $hari['jadwal'];
            $shiftDariFile = $gabungan['shift'] !== '' ? ($petaShift[mb_strtolower($gabungan['shift'])] ?? null) : null;
            // Shift ditentukan dari data scan (kolom shift di file bila ada, selain itu dari jam masuk & pulang),
            // bukan dari jadwal lama, supaya jadwal hasil impor sebelumnya yang keliru ikut terkoreksi.
            $shift = $shiftDariFile
                ?? $this->tebakShiftSesi($masuk, $pulang, $semuaShift, (bool) $gabungan['tunggal'])
                ?? ($hari['shift_dugaan'] ?? null)
                ?? $jadwalHari?->shift;
            if ($shift === null) {
                continue;
            }

            $tersimpan = Absensi::where('id_karyawan', $idKaryawan)->whereDate('tanggal_absen', $tanggal)->first();
            if ($tersimpan && $this->terkunci($tersimpan)) {
                $ringkasan['dilewati_sudah_dikonfirmasi']++;
                continue;
            }

            $masalahTambahan = [];

            if ($jadwalHari === null) {
                $jadwalHari = JadwalShift::firstOrCreate(
                    ['id_karyawan' => $idKaryawan, 'tanggal_jadwal' => $tanggal],
                    ['id_shift' => $shift->id_shift]
                );
                if ($jadwalHari->wasRecentlyCreated) {
                    $ringkasan['jadwal_dibuat']++;
                }
            }
            if ((string) $jadwalHari->id_shift !== (string) $shift->id_shift) {
                $jadwalHari->update(['id_shift' => $shift->id_shift]);
            }
            if ($gabungan['ganda']) {
                $masalahTambahan[] = 'Berpotensi ganda';
            }

            if ($gabungan['tunggal']) {
                [$jamMasuk, $jamPulang] = $this->tentukanMasukPulang($masuk, $shift);
            } else {
                $jamMasuk = $masuk?->format('H:i:s');
                $jamPulang = $pulang?->format('H:i:s');
            }

            if ($jamMasuk === null || $jamPulang === null) {
                if ($tersimpan) {
                    $jamMasuk ??= $tersimpan->jam_masuk;
                    $jamPulang ??= $tersimpan->jam_pulang;
                }
            }

            if ($masuk !== null && $pulang !== null
                && ($pulang->timestamp - $masuk->timestamp) < self::MIN_DURASI_KERJA_MENIT * 60) {
                $masalahTambahan[] = 'Durasi kerja terlalu singkat';
            }

            $hasil = AttendanceRules::evaluasi(
                $jamMasuk,
                $jamPulang,
                $shift->jam_mulai,
                $shift->jam_selesai,
                (int) $shift->toleransi_menit,
                (int) $shift->batas_pulang_awal_menit
            );
            $masalah = array_values(array_unique(array_merge($hasil['masalah'], $masalahTambahan)));
            $status = $masalah === [] ? $hasil['status'] : AttendanceRules::PERLU_DICEK;

            $this->simpanAbsensi($idKaryawan, $tanggal, $jadwalHari?->id_jadwal, $impor, $jamMasuk, $jamPulang, $status, $masalah, $ringkasan);
        }

        $this->tambahkanYangTidakAdaAbsen($baris, $awal, $akhir, $diproses, $jadwal, $impor, $ringkasan);

        return $ringkasan;
    }

    /**
     * Karyawan aktif yang tidak punya scan sama sekali pada hari kerja yang ada di file (misalnya sakit,
     * izin, cuti, atau memang tidak absen) tetap dimunculkan di rekap dengan status "Perlu Dicek",
     * supaya admin bisa mengonfirmasinya. Sebuah tanggal dianggap hari kerja bila sedikitnya
     * HARI_KERJA_MIN_PERSEN persen karyawan aktif punya data pada tanggal itu (hari libur tidak ikut ditandai).
     */
    private function tambahkanYangTidakAdaAbsen(array $baris, Carbon $awal, Carbon $akhir, array $diproses, $jadwal, ImporAbsensi $impor, array &$ringkasan): void
    {
        $hariIni = Carbon::today()->toDateString();
        $tanggalFile = array_values(array_unique(array_map(fn (array $b) => $b['waktu']->toDateString(), $baris)));
        $tanggalFile = array_values(array_filter(
            $tanggalFile,
            fn (string $t) => $t >= $awal->toDateString() && $t <= $akhir->toDateString() && $t <= $hariIni
        ));
        if ($tanggalFile === []) {
            return;
        }

        $karyawanAktif = Karyawan::where('status_karyawan', 'Aktif')->get(['id_karyawan']);
        if ($karyawanAktif->isEmpty()) {
            return;
        }

        $jumlahPerTanggal = [];
        foreach (array_keys($diproses) as $kunci) {
            $tanggal = substr($kunci, -10);
            $jumlahPerTanggal[$tanggal] = ($jumlahPerTanggal[$tanggal] ?? 0) + 1;
        }

        $sudahAda = [];
        foreach (Absensi::whereIn('tanggal_absen', $tanggalFile)->get(['id_karyawan', 'tanggal_absen']) as $a) {
            $sudahAda[$a->id_karyawan . '|' . $a->tanggal_absen->toDateString()] = true;
        }

        foreach ($tanggalFile as $tanggal) {
            $hadir = $jumlahPerTanggal[$tanggal] ?? 0;
            if ($hadir * 100 < self::HARI_KERJA_MIN_PERSEN * $karyawanAktif->count()) {
                continue;
            }

            foreach ($karyawanAktif as $k) {
                $kunci = $k->id_karyawan . '|' . $tanggal;
                if (isset($sudahAda[$kunci]) || isset($diproses[$kunci])) {
                    continue;
                }

                $this->simpanAbsensi(
                    $k->id_karyawan,
                    $tanggal,
                    $jadwal->get($kunci)?->id_jadwal,
                    $impor,
                    null,
                    null,
                    AttendanceRules::PERLU_DICEK,
                    ['Tidak ada di file Excel'],
                    $ringkasan
                );
            }
        }
    }

    private function simpanAbsensi(
        string $idKaryawan,
        string $tanggal,
        ?string $idJadwal,
        ImporAbsensi $impor,
        ?string $masuk,
        ?string $pulang,
        string $status,
        array $masalah,
        array &$ringkasan
    ): void {
        $ada = Absensi::where('id_karyawan', $idKaryawan)->whereDate('tanggal_absen', $tanggal)->first();

        if ($ada && $this->terkunci($ada)) {
            $ringkasan['dilewati_sudah_dikonfirmasi']++;

            return;
        }

        $data = [
            'id_jadwal' => $idJadwal,
            'id_impor' => $impor->id_impor,
            'jam_masuk' => $masuk,
            'jam_pulang' => $pulang,
            'status_kehadiran' => $status,
            'keterangan_absen' => $masalah === [] ? null : implode('; ', $masalah),
        ];

        if ($ada) {
            $ada->update($data);
            $absensi = $ada;
            $ringkasan['absensi_diperbarui']++;
            if ($status !== AttendanceRules::PERLU_DICEK) {
                KesalahanAbsensi::where('id_absensi', $absensi->id_absensi)
                    ->where('status_perbaikan', 'Belum diperbaiki')
                    ->delete();
            }
        } else {
            $absensi = Absensi::create(['id_karyawan' => $idKaryawan, 'tanggal_absen' => $tanggal] + $data);
            $ringkasan['absensi_dibuat']++;
        }

        if ($status === AttendanceRules::PERLU_DICEK) {
            $ringkasan['kesalahan_dicatat']++;
        }
    }

    private function terkunci(Absensi $absensi): bool
    {
        return $absensi->konfirmasi()->exists()
            || $absensi->kesalahan()->where('status_perbaikan', 'Selesai')->exists();
    }

    /**
     * Cara dengan kolom I/O. Kode 1 = masuk dan 2 = keluar, tetapi mesin tidak selalu konsisten:
     * ada kode lain (misalnya 4 atau 10), ada hari ketika scan pulang tercatat "masuk" (1 dan 1),
     * dan ada scan pagi yang tercatat "keluar" (2 dan 2). Karena itu kode I/O dipakai sebagai
     * petunjuk utama, lalu dikoreksi oleh urutan dan jarak jam scan:
     *  - kode selain 1/2: keluar bila ada sesi masuk yang masih berjalan, selain itu masuk;
     *  - "masuk" kedua yang datang 4 sampai 18 jam setelah masuk yang masih terbuka dianggap pulang;
     *  - "keluar" tanpa pasangan yang diikuti "keluar" lain 4 sampai 18 jam sesudahnya dianggap masuk.
     */
    private function susunSesi(array $scan): array
    {
        $sesi = [];
        $terbuka = null;
        $terakhir = null;
        $jumlah = count($scan);

        for ($i = 0; $i < $jumlah; $i++) {
            $waktu = $scan[$i]['waktu'];
            $shiftKolom = $scan[$i]['shift'];
            $arah = $scan[$i]['arah'];
            $tanpaKode = $arah === null;

            $terbukaAktif = $terbuka !== null
                && $this->selisihMenit($sesi[$terbuka]['masuk'], $waktu) <= self::MAKS_DURASI_SESI_MENIT;
            $terakhirAktif = $terakhir !== null
                && $sesi[$terakhir]['masuk'] !== null
                && $this->selisihMenit($sesi[$terakhir]['masuk'], $waktu) <= self::MAKS_DURASI_SESI_MENIT;

            if ($tanpaKode) {
                $arah = ($terbukaAktif || $terakhirAktif) ? 'keluar' : 'masuk';
            }

            if ($arah === 'masuk' && $terbuka !== null) {
                $jarak = $this->selisihMenit($sesi[$terbuka]['masuk'], $waktu);
                if ($jarak < self::MIN_JARAK_SCAN_MENIT) {
                    continue; // tap ganda di dekat masuk
                }
                if ($terbukaAktif && $jarak >= self::MIN_DURASI_WAJAR_MENIT) {
                    $arah = 'keluar'; // kode masuk dua kali: scan kedua sebenarnya pulang
                }
            }

            if ($arah === 'keluar' && ! $terbukaAktif && ! $terakhirAktif) {
                $berikut = $scan[$i + 1] ?? null;
                if ($berikut !== null && $berikut['arah'] !== 'masuk') {
                    $jarakBerikut = $this->selisihMenit($waktu, $berikut['waktu']);
                    if ($jarakBerikut >= self::MIN_DURASI_WAJAR_MENIT && $jarakBerikut <= self::MAKS_DURASI_SESI_MENIT) {
                        $arah = 'masuk'; // keluar tanpa pasangan yang diikuti keluar lain: sebenarnya masuk
                    }
                }
            }

            if ($arah === 'masuk') {
                $sesi[] = $this->sesiBaru($waktu, null, $shiftKolom);
                $terbuka = array_key_last($sesi);
                $terakhir = null;
                // Kode tak dikenal tanpa konteks: masuk atau pulang-nya baru ditentukan dari jam shift.
                $sesi[$terbuka]['tunggal'] = $tanpaKode;
                continue;
            }

            if ($terbukaAktif) {
                $sesi[$terbuka]['pulang'] = $waktu;
                $sesi[$terbuka]['tunggal'] = false;
                $terakhir = $terbuka;
                $terbuka = null;
                continue;
            }
            if ($terakhirAktif) {
                $sesi[$terakhir]['pulang'] = $waktu;
                continue;
            }
            if ($terakhir !== null && $this->selisihMenit($sesi[$terakhir]['pulang'], $waktu) < self::MIN_JARAK_SCAN_MENIT) {
                $sesi[$terakhir]['pulang'] = $waktu;
                continue;
            }
            $sesi[] = $this->sesiBaru(null, $waktu, $shiftKolom);
            $terakhir = array_key_last($sesi);
        }

        return $sesi;
    }

    /**
     * Menyusun sesi kerja hanya dari urutan jam scan (dipakai bila file tidak punya kolom I/O);      * Scan pertama membuka sesi (masuk). Scan berikutnya yang jaraknya sudah lewat batas durasi
     * sesi membuka sesi baru; yang masih di dalam batas dianggap pulang (scan terakhir yang dipakai).
     * Tap ganda yang berdekatan diabaikan. Dengan begitu shift malam (masuk malam, pulang pagi
     * hari berikutnya) tetap menjadi satu sesi.
     */
    private function susunSesiDariJam(array $scan): array
    {
        $sesi = [];
        $terbuka = null;

        foreach ($scan as $s) {
            $waktu = $s['waktu'];

            if ($terbuka !== null) {
                $jarak = $this->selisihMenit($sesi[$terbuka]['masuk'], $waktu);

                if ($jarak <= self::MAKS_DURASI_SESI_MENIT) {
                    if ($jarak < self::MIN_JARAK_SCAN_MENIT) {
                        continue;
                    }
                    $pulangSebelumnya = $sesi[$terbuka]['pulang'];
                    if ($pulangSebelumnya !== null && $this->selisihMenit($pulangSebelumnya, $waktu) >= self::MIN_JARAK_SCAN_MENIT) {
                        $sesi[$terbuka]['ganda'] = true;
                    }
                    $sesi[$terbuka]['pulang'] = $waktu;
                    continue;
                }
            }

            $sesi[] = $this->sesiBaru($waktu, null, $s['shift']);
            $terbuka = array_key_last($sesi);
        }

        foreach (array_keys($sesi) as $i) {
            $sesi[$i]['tunggal'] = $sesi[$i]['pulang'] === null;
        }

        return $sesi;
    }

    private function sesiBaru(?Carbon $masuk, ?Carbon $pulang, string $shift): array
    {
        return ['masuk' => $masuk, 'pulang' => $pulang, 'shift' => $shift, 'tunggal' => false, 'ganda' => false];
    }

    /** Beberapa sesi yang jatuh di tanggal yang sama digabung */
    private function gabungkanSesi(array $daftar): array
    {
        $masuk = null;
        $pulang = null;
        $shift = '';
        $ganda = count($daftar) > 1;

        foreach ($daftar as $s) {
            if ($s['masuk'] !== null && ($masuk === null || $s['masuk']->lt($masuk))) {
                $masuk = $s['masuk'];
            }
            if ($s['pulang'] !== null && ($pulang === null || $s['pulang']->gt($pulang))) {
                $pulang = $s['pulang'];
            }
            if ($shift === '' && $s['shift'] !== '') {
                $shift = $s['shift'];
            }
            $ganda = $ganda || $s['ganda'];
        }

        return [
            'masuk' => $masuk,
            'pulang' => $pulang,
            'shift' => $shift,
            'tunggal' => count($daftar) === 1 && $daftar[0]['tunggal'],
            'ganda' => $ganda,
        ];
    }

    /** Shift dan tanggal shift yang diduga dari scan masuk atau keluar */
    private function dugaShiftSesi(array $sesi, Collection $semuaShift): array
    {
        if ($sesi['masuk'] !== null) {
            return [$this->tebakShiftSesi($sesi['masuk'], $sesi['pulang'], $semuaShift, (bool) $sesi['tunggal']), $sesi['masuk']->copy()->startOfDay()];
        }

        $shift = $this->tebakShift($sesi['pulang'], $semuaShift, true);
        $lintasHari = $shift !== null
            && AttendanceRules::detik($shift->jam_selesai) <= AttendanceRules::detik($shift->jam_mulai);
        $tanggal = $lintasHari ? $sesi['pulang']->copy()->subDay() : $sesi['pulang']->copy();

        return [$shift, $tanggal->startOfDay()];
    }

    /** Jadwal untuk scan keluar tanpa masuk */
    private function cariJadwalUntukPulang(string $idKaryawan, Carbon $pulang, Collection $jadwal): ?JadwalShift
    {
        $terbaik = null;
        $selisihTerbaik = PHP_INT_MAX;

        foreach ([$pulang->copy()->subDay(), $pulang] as $hari) {
            $j = $jadwal->get($idKaryawan . '|' . $hari->toDateString());
            if (! $j || ! $j->shift) {
                continue;
            }
            $selisih = abs($pulang->timestamp - $this->waktuSelesaiShift($j->tanggal_jadwal, $j->shift)->timestamp);
            if ($selisih <= self::TOLERANSI_PULANG_MENIT * 60 && $selisih < $selisihTerbaik) {
                $terbaik = $j;
                $selisihTerbaik = $selisih;
            }
        }

        return $terbaik ?? $jadwal->get($idKaryawan . '|' . $pulang->toDateString());
    }

    /** Waktu selesai shift */
    private function waktuSelesaiShift(Carbon $tanggalJadwal, ShiftKerja $shift): Carbon
    {
        $selesai = $tanggalJadwal->copy()->startOfDay()->addSeconds(AttendanceRules::detik($shift->jam_selesai));
        if (AttendanceRules::detik($shift->jam_selesai) <= AttendanceRules::detik($shift->jam_mulai)) {
            $selesai->addDay();
        }

        return $selesai;
    }

    /** Satu scan saja (cara lama) */
    private function tentukanMasukPulang(?Carbon $scan, ShiftKerja $shift): array
    {
        if ($scan === null) {
            return [null, null];
        }

        $detik = AttendanceRules::detik($scan->format('H:i:s'));
        $keMulai = $this->jarakMelingkar($detik, AttendanceRules::detik($shift->jam_mulai));
        $keSelesai = $this->jarakMelingkar($detik, AttendanceRules::detik($shift->jam_selesai));

        return $keMulai <= $keSelesai
            ? [$scan->format('H:i:s'), null]
            : [null, $scan->format('H:i:s')];
    }

    /** Dugaan shift dari jam scan */
    private function tebakShift(Carbon $waktu, Collection $semuaShift, bool $untukPulang): ?ShiftKerja
    {
        $detik = AttendanceRules::detik($waktu->format('H:i:s'));

        return $semuaShift
            ->sortBy(fn (ShiftKerja $s) => $this->jarakMelingkar(
                $detik,
                AttendanceRules::detik($untukPulang ? $s->jam_selesai : $s->jam_mulai)
            ))
            ->first();
    }

    /**
     * Dugaan shift dari pasangan jam masuk & pulang: shift yang jam mulai dan jam selesainya
     * paling dekat dengan kedua scan. Shift malam (masuk malam, pulang pagi) jadi terbaca benar.
     */
    private function tebakShiftSesi(?Carbon $masuk, ?Carbon $pulang, Collection $semuaShift, bool $tunggal = false): ?ShiftKerja
    {
        if ($masuk === null && $pulang === null) {
            return null;
        }
        if ($masuk === null || $pulang === null) {
            $waktu = $masuk ?? $pulang;
            if ($tunggal) {
                // Satu scan saja: shift yang jam mulai atau jam selesainya paling dekat dengan scan itu.
                $detik = AttendanceRules::detik($waktu->format('H:i:s'));

                return $semuaShift
                    ->sortBy(fn (ShiftKerja $s) => min(
                        $this->jarakMelingkar($detik, AttendanceRules::detik($s->jam_mulai)),
                        $this->jarakMelingkar($detik, AttendanceRules::detik($s->jam_selesai))
                    ))
                    ->first();
            }

            return $this->tebakShift($waktu, $semuaShift, $masuk === null);
        }

        $detikMasuk = AttendanceRules::detik($masuk->format('H:i:s'));
        $detikPulang = AttendanceRules::detik($pulang->format('H:i:s'));

        return $semuaShift
            ->sortBy(fn (ShiftKerja $s) => $this->jarakMelingkar($detikMasuk, AttendanceRules::detik($s->jam_mulai))
                + $this->jarakMelingkar($detikPulang, AttendanceRules::detik($s->jam_selesai)))
            ->first();
    }

    /** Jarak dua jam dalam sehari */
    private function jarakMelingkar(int $a, int $b): int
    {
        $selisih = abs($a - $b);

        return min($selisih, 86400 - $selisih);
    }

    private function selisihMenit(Carbon $a, Carbon $b): float
    {
        return abs($a->timestamp - $b->timestamp) / 60;
    }

    /** Peta karyawan aktif untuk pencocokan */
    private function petaKaryawan(): array
    {
        $punyaPin = Schema::hasColumn('karyawan', 'pin');
        $peta = ['pin' => [], 'nip' => [], 'nama' => []];

        foreach (Karyawan::where('status_karyawan', 'Aktif')->get() as $k) {
            if ($punyaPin && $k->pin !== null && trim((string) $k->pin) !== '') {
                $peta['pin'][trim((string) $k->pin)] = $k;
            }
            if ($k->nip !== null && $k->nip !== '') {
                $peta['nip'][$this->normNip($k->nip)] = $k;
            }
            $peta['nama'][$this->normNama($k->nama_karyawan)] = $k;
        }

        return $peta;
    }

    private function cocokkanKaryawan(array $b, array $peta): ?Karyawan
    {
        if ($b['pin'] !== '' && isset($peta['pin'][$b['pin']])) {
            return $peta['pin'][$b['pin']];
        }
        if ($b['kunci'] !== '' && isset($peta['nip'][$this->normNip($b['kunci'])])) {
            return $peta['nip'][$this->normNip($b['kunci'])];
        }
        if ($b['nama'] !== '' && isset($peta['nama'][$this->normNama($b['nama'])])) {
            return $peta['nama'][$this->normNama($b['nama'])];
        }

        return null;
    }

    private function bacaBaris(string $path): array
    {
        $sheet = IOFactory::load($path)->getActiveSheet();
        $data = $sheet->toArray(null, true, false, false);

        $barisHeader = null;
        $kolom = [];
        foreach (array_slice($data, 0, 15, true) as $i => $row) {
            $peta = [];
            foreach ($row as $idx => $sel) {
                $peta[$this->normHeader((string) $sel)] = $idx;
            }
            $nip = $this->cariKolom($peta, self::ALIAS_NIP);
            $pin = $this->cariKolom($peta, self::ALIAS_PIN);
            $nama = $this->cariKolom($peta, self::ALIAS_NAMA);
            $waktu = $this->cariKolom($peta, self::ALIAS_WAKTU);
            $tgl = $this->cariKolom($peta, self::ALIAS_TANGGAL);
            $jam = $this->cariKolom($peta, self::ALIAS_JAM);
            $shiftKol = $this->cariKolom($peta, self::ALIAS_SHIFT);
            $io = $this->cariKolom($peta, self::ALIAS_IO);
            $punyaWaktu = $waktu !== null || ($tgl !== null && $jam !== null);
            if (($nip !== null || $pin !== null || $nama !== null) && $punyaWaktu) {
                $barisHeader = $i;
                $kolom = [
                    'nip' => $nip, 'pin' => $pin, 'nama' => $nama, 'waktu' => $waktu,
                    'tgl' => $tgl, 'jam' => $jam, 'shift' => $shiftKol, 'io' => $io,
                ];
                break;
            }
        }

        if ($barisHeader === null) {
            throw new InvalidArgumentException(
                'Header tidak ditemukan. File harus punya kolom NIP/PIN, Nama, dan Waktu (atau Tanggal + Jam).'
            );
        }

        $hasil = [];
        foreach (array_slice($data, $barisHeader + 1) as $row) {
            $waktu = $this->bacaWaktu($row, $kolom);
            if ($waktu === null) {
                continue;
            }

            $pin = $kolom['pin'] !== null ? $this->teks($row[$kolom['pin']] ?? '') : '';
            $nip = $kolom['nip'] !== null ? $this->teks($row[$kolom['nip']] ?? '') : '';

            $hasil[] = [
                'kunci' => $kolom['nip'] !== null ? $nip : $pin,
                'pin' => $pin,
                'nama' => $kolom['nama'] !== null ? $this->teks($row[$kolom['nama']] ?? '') : '',
                'shift' => $kolom['shift'] !== null ? $this->teks($row[$kolom['shift']] ?? '') : '',
                'arah' => $kolom['io'] !== null ? $this->bacaArah($row[$kolom['io']] ?? null) : null,
                'waktu' => $waktu,
            ];
        }

        return $hasil;
    }

    /** Ada kolom I/O yang berisi kode masuk (1) atau keluar (2)? */
    private function adaKolomIo(array $baris): bool
    {
        foreach ($baris as $b) {
            if ($b['arah'] !== null) {
                return true;
            }
        }

        return false;
    }

    /** Arah scan dari kolom I/O */
    private function bacaArah(mixed $nilai): ?string
    {
        $teks = mb_strtolower($this->teks($nilai));
        if ($teks === '') {
            return null;
        }

        return match ($teks) {
            '1', 'masuk', 'in' => 'masuk',
            '2', 'keluar', 'pulang', 'out' => 'keluar',
            default => null,
        };
    }

    private function bacaWaktu(array $row, array $kolom): ?Carbon
    {
        if ($kolom['waktu'] !== null) {
            return $this->parseWaktu($row[$kolom['waktu']] ?? null);
        }

        $tanggal = $this->parseWaktu($row[$kolom['tgl']] ?? null);
        $jam = $row[$kolom['jam']] ?? null;
        if ($tanggal === null || $jam === null || $jam === '') {
            return null;
        }

        if (is_numeric($jam) && (float) $jam < 1) {
            $detik = (int) round((float) $jam * 86400);

            return $tanggal->copy()->startOfDay()->addSeconds($detik);
        }
        if ($jam instanceof DateTimeInterface) {
            return $tanggal->copy()->setTimeFromTimeString($jam->format('H:i:s'));
        }
        if (! preg_match('/^\d{1,2}[:.]\d{2}([:.]\d{2})?$/', trim((string) $jam))) {
            return null;
        }

        return $tanggal->copy()->setTimeFromTimeString(str_replace('.', ':', trim((string) $jam)));
    }

    private function parseWaktu(mixed $nilai): ?Carbon
    {
        if ($nilai === null || $nilai === '') {
            return null;
        }
        $tz = config('app.timezone');

        if ($nilai instanceof DateTimeInterface) {
            return Carbon::parse($nilai->format('Y-m-d H:i:s'), $tz);
        }
        if (is_numeric($nilai) && (float) $nilai > 20000) {
            $dt = ExcelDate::excelToDateTimeObject((float) $nilai);

            return Carbon::parse($dt->format('Y-m-d H:i:s'), $tz);
        }

        $teks = trim((string) $nilai);
        $formatDicoba = [
            'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'Y-m-d H:i:s', 'Y-m-d H:i',
            '!d/m/Y', '!d-m-Y', '!Y-m-d',
        ];
        foreach ($formatDicoba as $format) {
            try {
                $dt = Carbon::createFromFormat($format, $teks, $tz);
            } catch (\Throwable) {
                continue;
            }
            $galat = \DateTimeImmutable::getLastErrors();
            if ($dt !== false && ($galat === false || ($galat['warning_count'] + $galat['error_count']) === 0)) {
                return $dt;
            }
        }

        return null;
    }

    private function cariKolom(array $peta, array $alias): ?int
    {
        foreach ($alias as $a) {
            if (array_key_exists($a, $peta)) {
                return $peta[$a];
            }
        }

        return null;
    }

    private function normHeader(string $teks): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($teks)));
    }

    private function normNama(string $nama): string
    {
        return preg_replace('/\s+/', ' ', mb_strtolower(trim($nama)));
    }

    /** Normalisasi NIP */
    private function normNip(string $nip): string
    {
        return ltrim(preg_replace('/[^0-9a-z]/i', '', mb_strtolower($nip)), '0');
    }

    private function teks(mixed $nilai): string
    {
        if (is_float($nilai) && floor($nilai) === $nilai) {
            return (string) (int) $nilai;
        }

        return trim((string) $nilai);
    }
}