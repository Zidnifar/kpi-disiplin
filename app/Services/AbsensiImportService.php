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

    private const MIN_JARAK_SCAN_MENIT = 60;

    private const MAKS_DURASI_SESI_MENIT = 18 * 60;

    private const MIN_DURASI_KERJA_MENIT = 120;
    private const TOLERANSI_PULANG_MENIT = 6 * 60;

    public const STATUS_DIPROSES = 'Diproses';
    public const STATUS_SELESAI = 'Selesai';
    public const STATUS_PERINGATAN = 'Selesai dengan peringatan';

    /**
     * @param string $path      lokasi file di server
     * @param string $periode   bulan data, format YYYY-MM
     * @return array<string,mixed> ringkasan hasil impor
     */
    public function import(string $path, string $periode, string $idPengguna, string $namaFile): array
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $periode)) {
            throw new InvalidArgumentException('Periode harus berformat YYYY-MM.');
        }

        $awal = Carbon::parse($periode . '-01')->startOfMonth();
        $akhir = $awal->copy()->endOfMonth();
        $baris = $this->bacaBaris($path);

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

            return ['id_impor' => $impor->id_impor] + $ringkasan;
        });
    }

    /**
     * @return array{total:int, contoh:array<int,array<string,string>>}
     */
    public function pratinjau(string $path, int $jumlah = 5): array
    {
        $baris = $this->bacaBaris($path);
        $adaIo = $this->adaKolomIo($baris);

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
            $daftarSesi = $adaIo ? $this->susunSesi($scan) : $this->sesiPerHari($scan);
            $pertama = $scan[0];

            foreach ($daftarSesi as $sesi) {
                $acuan = $sesi['masuk'] ?? $sesi['pulang'];
                $jamMasuk = $sesi['masuk']?->format('H:i') ?? '—';
                $contoh[] = [
                    'nip' => $pertama['kunci'] !== '' ? $pertama['kunci'] : '—',
                    'nama' => $pertama['nama'],
                    'tanggal' => $acuan->translatedFormat('d M Y'),
                    'shift' => $pertama['shift'],
                    'jam' => $jamMasuk,   
                    'masuk' => $jamMasuk,
                    'pulang' => $sesi['pulang']?->format('H:i') ?? '—',
                ];
            }
        }

        return ['total' => count($baris), 'contoh' => array_slice($contoh, 0, $jumlah)];
    }

    // ------------------------------------------------------------------ pemrosesan

    /**
     * @param array<int,array{kunci:string,pin:string,nama:string,shift:string,arah:?string,waktu:Carbon}> $baris
     * @return array<string,mixed>
     */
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
            'tidak_cocok' => [],
        ];

        $adaIo = $this->adaKolomIo($baris);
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

        $perHari = [];
        foreach ($scanPerKaryawan as $idKaryawan => $scan) {
            usort($scan, fn (array $a, array $b) => $a['waktu']->timestamp <=> $b['waktu']->timestamp);
            $daftarSesi = $adaIo ? $this->susunSesi($scan) : $this->sesiPerHari($scan);

            foreach ($daftarSesi as $sesi) {
                if ($sesi['masuk'] !== null) {
                    $tanggal = $sesi['masuk']->toDateString();
                    $jadwalHari = $jadwal->get($idKaryawan . '|' . $tanggal);
                } else {
                    $jadwalHari = $this->cariJadwalUntukPulang($idKaryawan, $sesi['pulang'], $jadwal);
                    $tanggal = $jadwalHari ? $jadwalHari->tanggal_jadwal->toDateString() : $sesi['pulang']->toDateString();
                }

                if ($tanggal < $awal->toDateString() || $tanggal > $akhir->toDateString()) {
                    $ringkasan['baris_di_luar_periode']++;
                    continue;
                }

                $kunci = $idKaryawan . '|' . $tanggal;
                $perHari[$kunci]['id_karyawan'] = $idKaryawan;
                $perHari[$kunci]['tanggal'] = $tanggal;
                $perHari[$kunci]['jadwal'] = $jadwalHari;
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
            $shift = $jadwalHari?->shift
                ?? $shiftDariFile
                ?? $this->tebakShift($masuk ?? $pulang, $semuaShift, $masuk === null);
            if ($shift === null) {
                continue; 
            }

            $masalahTambahan = [];
            if ($jadwalHari === null && $shiftDariFile === null) {
                $masalahTambahan[] = 'Tidak ada jadwal';
            }
            if ($jadwalHari === null && $shiftDariFile !== null) {
                $jadwalHari = JadwalShift::create([
                    'id_karyawan' => $idKaryawan,
                    'id_shift' => $shiftDariFile->id_shift,
                    'tanggal_jadwal' => $tanggal,
                ]);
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
                $tersimpan = Absensi::where('id_karyawan', $idKaryawan)->whereDate('tanggal_absen', $tanggal)->first();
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

        $tanggalScan = array_map(fn (array $b) => $b['waktu']->toDateString(), $baris);
        $tglAwalFile = $tanggalScan === [] ? null : min($tanggalScan);
        $tglAkhirFile = $tanggalScan === [] ? null : max($tanggalScan);

        $hariIni = Carbon::today()->toDateString();
        foreach ($jadwal as $kunci => $j) {
            $tanggal = $j->tanggal_jadwal->toDateString();
            if (isset($diproses[$kunci]) || $tanggal > $hariIni || $tanggal < $awal->toDateString()) {
                continue;
            }
            if ($tglAwalFile === null || $tanggal < $tglAwalFile || $tanggal > $tglAkhirFile) {
                continue;
            }
            if (Absensi::where('id_karyawan', $j->id_karyawan)->whereDate('tanggal_absen', $tanggal)->exists()) {
                continue;
            }
            $this->simpanAbsensi(
                $j->id_karyawan,
                $tanggal,
                $j->id_jadwal,
                $impor,
                null,
                null,
                AttendanceRules::PERLU_DICEK,
                ['Tidak ada di file Excel'],
                $ringkasan
            );
        }

        return $ringkasan;
    }

    /**
     * @param array<int,string> $masalah
     * @param array<string,mixed> $ringkasan
     */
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
            KesalahanAbsensi::where('id_absensi', $absensi->id_absensi)
                ->where('status_perbaikan', 'Belum diperbaiki')
                ->delete();
        } else {
            $absensi = Absensi::create(['id_karyawan' => $idKaryawan, 'tanggal_absen' => $tanggal] + $data);
            $ringkasan['absensi_dibuat']++;
        }

        foreach ($masalah as $jenis) {
            KesalahanAbsensi::create([
                'id_absensi' => $absensi->id_absensi,
                'jenis_kesalahan' => $jenis,
                'status_perbaikan' => 'Belum diperbaiki',
            ]);
            $ringkasan['kesalahan_dicatat']++;
        }
    }

    private function terkunci(Absensi $absensi): bool
    {
        return $absensi->konfirmasi()->exists()
            || $absensi->kesalahan()->where('status_perbaikan', 'Selesai')->exists();
    }

    // ------------------------------------------------------------------ pasangan masuk-keluar

    /**
     *
     * @param array<int,array<string,mixed>> $scan 
     * @return array<int,array<string,mixed>> 
     */
    private function susunSesi(array $scan): array
    {
        $sesi = [];
        $terbuka = null;  
        $terakhir = null; 
        foreach ($scan as $s) {
            if ($s['arah'] === 'lain') {
                continue;
            }

            $waktu = $s['waktu'];
            $arah = $s['arah'] ?? ($terbuka === null ? 'masuk' : 'keluar');

            if ($arah === 'masuk') {
                if ($terbuka !== null && $this->selisihMenit($sesi[$terbuka]['masuk'], $waktu) < self::MIN_JARAK_SCAN_MENIT) {
                    continue; // tap ganda
                }
                $sesi[] = $this->sesiBaru($waktu, null, $s['shift']);
                $terbuka = array_key_last($sesi);
                $terakhir = null;
                continue;
            }

            // keluar
            if ($terbuka !== null && $this->selisihMenit($sesi[$terbuka]['masuk'], $waktu) <= self::MAKS_DURASI_SESI_MENIT) {
                $sesi[$terbuka]['pulang'] = $waktu;
                $terakhir = $terbuka;
                $terbuka = null;
                continue;
            }
            if ($terakhir !== null
                && $sesi[$terakhir]['masuk'] !== null
                && $this->selisihMenit($sesi[$terakhir]['masuk'], $waktu) <= self::MAKS_DURASI_SESI_MENIT) {
                $sesi[$terakhir]['pulang'] = $waktu;
                continue;
            }
            if ($terakhir !== null && $this->selisihMenit($sesi[$terakhir]['pulang'], $waktu) < self::MIN_JARAK_SCAN_MENIT) {
                $sesi[$terakhir]['pulang'] = $waktu; 
                continue;
            }
            $sesi[] = $this->sesiBaru(null, $waktu, $s['shift']);
            $terakhir = array_key_last($sesi);
        }

        return $sesi;
    }

    /**
     *
     * @param array<int,array<string,mixed>> $scan 
     * @return array<int,array<string,mixed>>
     */
    private function sesiPerHari(array $scan): array
    {
        $perTanggal = [];
        foreach ($scan as $s) {
            $perTanggal[$s['waktu']->toDateString()][] = $s;
        }

        $sesi = [];
        foreach ($perTanggal as $scanHari) {
            $pertama = $scanHari[0];
            $terakhir = $scanHari[count($scanHari) - 1];

            $item = $this->sesiBaru($pertama['waktu'], null, $pertama['shift']);
            if (count($scanHari) >= 2 && $this->selisihMenit($pertama['waktu'], $terakhir['waktu']) >= self::MIN_JARAK_SCAN_MENIT) {
                $item['pulang'] = $terakhir['waktu'];
            } else {
                $item['tunggal'] = true;
            }
            $item['ganda'] = count($scanHari) > 2;
            $sesi[] = $item;
        }

        return $sesi;
    }

    /** @return array<string,mixed> */
    private function sesiBaru(?Carbon $masuk, ?Carbon $pulang, string $shift): array
    {
        return ['masuk' => $masuk, 'pulang' => $pulang, 'shift' => $shift, 'tunggal' => false, 'ganda' => false];
    }

    /**
     *
     * @param array<int,array<string,mixed>> $daftar
     * @return array{masuk:?Carbon,pulang:?Carbon,shift:string,tunggal:bool,ganda:bool}
     */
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

    
    private function waktuSelesaiShift(Carbon $tanggalJadwal, ShiftKerja $shift): Carbon
    {
        $selesai = $tanggalJadwal->copy()->startOfDay()->addSeconds(AttendanceRules::detik($shift->jam_selesai));
        if (AttendanceRules::detik($shift->jam_selesai) <= AttendanceRules::detik($shift->jam_mulai)) {
            $selesai->addDay();
        }

        return $selesai;
    }

    /**
     *
     * @return array{0:?string,1:?string} 
     */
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
    private function jarakMelingkar(int $a, int $b): int
    {
        $selisih = abs($a - $b);

        return min($selisih, 86400 - $selisih);
    }

    private function selisihMenit(Carbon $a, Carbon $b): float
    {
        return abs($a->timestamp - $b->timestamp) / 60;
    }

    // ------------------------------------------------------------------ pencocokan karyawan

    /**
     * Peta karyawan aktif untuk pencocokan: PIN mesin (bila kolomnya ada), NIP, lalu nama.
     *
     * @return array{pin:array<string,Karyawan>,nip:array<string,Karyawan>,nama:array<string,Karyawan>}
     */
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

    /** @param array{kunci:string,pin:string,nama:string} $b */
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

    // ------------------------------------------------------------------ pembacaan file

    /**
     * @return array<int,array{kunci:string,pin:string,nama:string,shift:string,arah:?string,waktu:Carbon}>
     */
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
    private function adaKolomIo(array $baris): bool
    {
        foreach ($baris as $b) {
            if ($b['arah'] !== null) {
                return true;
            }
        }

        return false;
    }

    private function bacaArah(mixed $nilai): ?string
    {
        $teks = mb_strtolower($this->teks($nilai));
        if ($teks === '') {
            return null;
        }

        return match ($teks) {
            '1', 'masuk', 'in' => 'masuk',
            '2', 'keluar', 'pulang', 'out' => 'keluar',
            default => 'lain', 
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
        if (is_numeric($nilai) && (float) $nilai > 20000) { // nomor seri tanggal Excel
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