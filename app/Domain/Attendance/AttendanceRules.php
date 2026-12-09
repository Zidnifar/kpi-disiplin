<?php

declare(strict_types=1);

namespace App\Domain\Attendance;

/** Aturan absensi */
final class AttendanceRules
{
    public const HADIR = 'Hadir';
    public const TERLAMBAT = 'Terlambat';
    public const PULANG_AWAL = 'Pulang Awal';
    public const TERLAMBAT_PULANG_AWAL = 'Terlambat dan Pulang Awal';
    public const PERLU_DICEK = 'Perlu Dicek';
    public const ALPA = 'Alpa';
    public const CUTI = 'Cuti';
    public const IZIN_RESMI = 'Izin Resmi';
    public const SAKIT_SKD = 'Sakit dengan SKD';
    public const SAKIT_TANPA_SKD = 'Sakit Tanpa SKD';
    public const IZIN_TANPA_PROSEDUR = 'Izin Tanpa Prosedur';

    private const SEHARI = 86400;

    /** Jam menjadi detik */
    public static function detik(string $waktu): int
    {
        $bagian = explode(':', $waktu);

        return ((int) $bagian[0]) * 3600 + ((int) ($bagian[1] ?? 0)) * 60 + (int) ($bagian[2] ?? 0);
    }

    public static function evaluasi(
        ?string $masuk,
        ?string $pulang,
        string $jamMulai,
        string $jamSelesai,
        int $toleransiMenit = 0,
        int $batasPulangAwalMenit = 60
    ): array {
        $masalah = [];
        $terlambat = false;
        $pulangAwal = false;

        $mulai = self::detik($jamMulai);
        $selesai = self::detik($jamSelesai);
        $lintasHari = $selesai <= $mulai;

        if ($masuk === null) {
            $masalah[] = 'Jam masuk kosong';
        } else {
            // Shift malam (melewati tengah malam) tidak diberi status terlambat.
            $terlambat = ! $lintasHari
                && self::detik($masuk) > $mulai + $toleransiMenit * 60;
        }

        if ($pulang === null) {
            $masalah[] = 'Jam pulang kosong';
        } else {
            $detikPulang = self::detik($pulang);
            if ($lintasHari) {
                $selesai += self::SEHARI;
                if ($detikPulang < $mulai) {
                    $detikPulang += self::SEHARI;
                }
            }
            $pulangAwal = $detikPulang <= $selesai - $batasPulangAwalMenit * 60;
        }

        if ($masalah !== []) {
            $status = self::PERLU_DICEK;
        } elseif ($terlambat && $pulangAwal) {
            $status = self::TERLAMBAT_PULANG_AWAL;
        } elseif ($terlambat) {
            $status = self::TERLAMBAT;
        } elseif ($pulangAwal) {
            $status = self::PULANG_AWAL;
        } else {
            $status = self::HADIR;
        }

        return [
            'status' => $status,
            'terlambat' => $terlambat,
            'pulang_awal' => $pulangAwal,
            'masalah' => $masalah,
        ];
    }

    /** Pelanggaran dari status kehadiran */
    public static function pelanggaranDariStatus(string $status): array
    {
        return match ($status) {
            self::TERLAMBAT, self::PULANG_AWAL => ['TMK' => 1],
            self::TERLAMBAT_PULANG_AWAL => ['TMK' => 2],
            self::ALPA => ['A' => 1],
            self::IZIN_TANPA_PROSEDUR => ['ITMTP' => 1],
            self::SAKIT_TANPA_SKD => ['STSK' => 1],
            default => [],
        };
    }

    /** Status yang tidak dihitung */
    public static function statusTidakDihitung(): array
    {
        return [self::CUTI, self::IZIN_RESMI, self::SAKIT_SKD];
    }

    /** Status pilihan admin */
    public static function statusPilihan(): array
    {
        return [
            self::HADIR,
            self::TERLAMBAT,
            self::PULANG_AWAL,
            self::TERLAMBAT_PULANG_AWAL,
            self::ALPA,
            self::CUTI,
            self::IZIN_RESMI,
            self::SAKIT_SKD,
            self::SAKIT_TANPA_SKD,
            self::IZIN_TANPA_PROSEDUR,
        ];
    }

    /** Kelompok status untuk rekap */
    public static function kelompok(string $status): string
    {
        return match ($status) {
            self::HADIR, self::PULANG_AWAL => 'hadir',
            self::TERLAMBAT, self::TERLAMBAT_PULANG_AWAL => 'terlambat',
            self::CUTI, self::IZIN_RESMI, self::SAKIT_SKD, self::SAKIT_TANPA_SKD, self::IZIN_TANPA_PROSEDUR => 'izin',
            self::ALPA => 'alpa',
            default => 'cek',
        };
    }
}