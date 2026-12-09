<?php

namespace App\Services;

use App\Domain\Attendance\AttendanceRules;
use App\Models\Absensi;
use App\Models\KesalahanAbsensi;
use App\Models\JadwalShift;
use App\Models\KonfirmasiAbsensi;
use App\Models\ShiftKerja;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Alur konfirmasi kehadiran:
 *  1. karyawan mengirim konfirmasi ("data benar" atau "perlu koreksi")      -> kirimKonfirmasi()
 *  2. admin memverifikasi (data diperbarui) atau menolak                      -> verifikasi() / tolak()
 *  3. atau admin langsung menetapkan status dari halaman Pemeriksaan Kesalahan -> tetapkanStatus()
 * Absensi yang sudah punya konfirmasi / kesalahan selesai tidak ditimpa lagi oleh impor ulang.
 */
class AbsensiKoreksiService
{
    public const MENUNGGU = 'Menunggu verifikasi';
    public const TERVERIFIKASI = 'Terverifikasi';
    public const DITOLAK = 'Ditolak';

    public const JAWABAN_BENAR = 'Benar';
    public const JAWABAN_KOREKSI = 'Koreksi';

    public function kirimKonfirmasi(
        Absensi $absensi,
        string $jawaban,
        ?string $jamMasukKoreksi,
        ?string $jamPulangKoreksi,
        ?string $alasan
    ): KonfirmasiAbsensi {
        if (! in_array($jawaban, [self::JAWABAN_BENAR, self::JAWABAN_KOREKSI], true)) {
            throw new DomainException('Jawaban konfirmasi tidak dikenal.');
        }

        return DB::transaction(function () use ($absensi, $jawaban, $jamMasukKoreksi, $jamPulangKoreksi, $alasan) {
            $ada = KonfirmasiAbsensi::where('id_absensi', $absensi->id_absensi)->lockForUpdate()->first();
            if ($ada && $ada->status_konfir !== self::DITOLAK) {
                throw new DomainException('Data kehadiran ini sudah dikonfirmasi.');
            }

            $koreksi = $jawaban === self::JAWABAN_KOREKSI;
            $data = [
                'tanggal_konfir' => now(),
                'jawaban_konfir' => $jawaban,
                'jam_masuk_koreksi' => $koreksi ? $this->jam($jamMasukKoreksi) : null,
                'jam_pulang_koreksi' => $koreksi ? $this->jam($jamPulangKoreksi) : null,
                'alasan' => $alasan,
                'status_konfir' => self::MENUNGGU,
                'id_pemverifikasi' => null,
                'tanggal_verifikasi' => null,
                'catatan_verifikasi' => null,
            ];

            if ($ada) {
                $ada->update($data);

                return $ada->refresh();
            }

            return KonfirmasiAbsensi::create(['id_absensi' => $absensi->id_absensi] + $data);
        });
    }

    /** Admin menyetujui konfirmasi: jam koreksi diterapkan, status dihitung ulang, kesalahan diselesaikan. */
    public function verifikasi(KonfirmasiAbsensi $konfirmasi, string $idPengguna, ?string $catatan = null): void
    {
        DB::transaction(function () use ($konfirmasi, $idPengguna, $catatan) {
            $konfir = KonfirmasiAbsensi::lockForUpdate()->findOrFail($konfirmasi->id_konfir);
            if ($konfir->status_konfir !== self::MENUNGGU) {
                throw new DomainException('Konfirmasi ini sudah diproses.');
            }

            $absensi = Absensi::with('jadwal.shift')->findOrFail($konfir->id_absensi);
            $koreksi = $konfir->jawaban_konfir === self::JAWABAN_KOREKSI;
            $masuk = ($koreksi && $konfir->jam_masuk_koreksi) ? $konfir->jam_masuk_koreksi : $absensi->jam_masuk;
            $pulang = ($koreksi && $konfir->jam_pulang_koreksi) ? $konfir->jam_pulang_koreksi : $absensi->jam_pulang;

            // Verifikasi memakai shift yang sudah terhubung ke jadwal absensi.
            // Jam scan yang tidak dikoreksi tetap dipertahankan.
            $idShift = $absensi->jadwal?->id_shift;
            $shift = $idShift !== null ? ShiftKerja::find($idShift) : $absensi->jadwal?->shift;
            if ($shift === null) {
                throw new DomainException('Shift untuk data ini tidak ditemukan. Tambahkan shift kerja lebih dulu.');
            }

            $hasil = AttendanceRules::evaluasi(
                $masuk,
                $pulang,
                $shift->jam_mulai,
                $shift->jam_selesai,
                (int) $shift->toleransi_menit,
                (int) $shift->batas_pulang_awal_menit
            );
            // Status akhir harus dihitung dari jam masuk/pulang final, bukan status lama
            // (yang biasanya masih 'Perlu Dicek' sebelum konfirmasi diverifikasi).
            $status = $hasil['status'];

            $absensi->update([
                'jam_masuk' => $masuk,
                'jam_pulang' => $pulang,
                'status_kehadiran' => $status,
                'keterangan_absen' => null,
            ]);
            $this->selesaikanKesalahan($absensi->id_absensi, $idPengguna, $catatan ?? 'Diselesaikan lewat verifikasi konfirmasi karyawan');

            $konfir->update([
                'status_konfir' => self::TERVERIFIKASI,
                'id_pemverifikasi' => $idPengguna,
                'tanggal_verifikasi' => now(),
                'catatan_verifikasi' => $catatan,
            ]);
        });
    }

    public function tolak(KonfirmasiAbsensi $konfirmasi, string $idPengguna, string $catatan): void
    {
        DB::transaction(function () use ($konfirmasi, $idPengguna, $catatan) {
            $konfir = KonfirmasiAbsensi::lockForUpdate()->findOrFail($konfirmasi->id_konfir);
            if ($konfir->status_konfir !== self::MENUNGGU) {
                throw new DomainException('Konfirmasi ini sudah diproses.');
            }
            $konfir->update([
                'status_konfir' => self::DITOLAK,
                'id_pemverifikasi' => $idPengguna,
                'tanggal_verifikasi' => now(),
                'catatan_verifikasi' => $catatan,
            ]);
        });
    }

    /** Admin menetapkan status akhir (dan jam final, bila perlu) untuk absensi bermasalah. */
    public function tetapkanStatus(
        Absensi $absensi,
        string $status,
        ?string $jamMasuk,
        ?string $jamPulang,
        ?string $catatan,
        string $idPengguna,
        ?string $idShift = null
    ): void {
        if (! in_array($status, AttendanceRules::statusPilihan(), true)) {
            throw new DomainException('Status kehadiran tidak valid.');
        }

        DB::transaction(function () use ($absensi, $status, $jamMasuk, $jamPulang, $catatan, $idPengguna, $idShift) {
            // Jika jadwal belum ada, admin harus memilih shift secara eksplisit; jangan menebak.
            if ($idShift !== null) {
                $jadwal = JadwalShift::firstOrNew([
                    'id_karyawan' => $absensi->id_karyawan,
                    'tanggal_jadwal' => $absensi->tanggal_absen->toDateString(),
                ]);
                $jadwal->id_shift = $idShift;
                $jadwal->save();
                $absensi->id_jadwal = $jadwal->id_jadwal;
            }

            // Jam yang sudah tercatat dari mesin tidak boleh hilang bila admin tidak mengisinya.
            $jamMasukAkhir = $this->jam($jamMasuk) ?? $absensi->jam_masuk;
            $jamPulangAkhir = $this->jam($jamPulang) ?? $absensi->jam_pulang;

            // Catat jejak konfirmasi supaya data ini tidak tertimpa impor ulang dan tampil "Terkonfirmasi".
            if (! KesalahanAbsensi::where('id_absensi', $absensi->id_absensi)->exists()) {
                $masalahAwal = trim(explode(';', (string) $absensi->keterangan_absen)[0]);
                KesalahanAbsensi::create([
                    'id_absensi' => $absensi->id_absensi,
                    'jenis_kesalahan' => mb_substr($masalahAwal !== '' ? $masalahAwal : 'Konfirmasi admin', 0, 50),
                    'status_perbaikan' => 'Belum diperbaiki',
                ]);
            }

            $absensi->update([
                'jam_masuk' => $jamMasukAkhir,
                'jam_pulang' => $jamPulangAkhir,
                'status_kehadiran' => $status,
                'keterangan_absen' => null,
            ]);
            $this->selesaikanKesalahan($absensi->id_absensi, $idPengguna, $catatan);

            // konfirmasi karyawan yang masih menunggu ikut dianggap selesai agar tidak menggantung
            KonfirmasiAbsensi::where('id_absensi', $absensi->id_absensi)
                ->where('status_konfir', self::MENUNGGU)
                ->update([
                    'status_konfir' => self::TERVERIFIKASI,
                    'id_pemverifikasi' => $idPengguna,
                    'tanggal_verifikasi' => now(),
                    'catatan_verifikasi' => 'Diselesaikan lewat Pemeriksaan Kesalahan',
                ]);
        });
    }

    private function selesaikanKesalahan(string $idAbsensi, string $idPengguna, ?string $catatan): void
    {
        KesalahanAbsensi::where('id_absensi', $idAbsensi)
            ->where('status_perbaikan', '!=', 'Selesai')
            ->update([
                'status_perbaikan' => 'Selesai',
                'id_pengguna' => $idPengguna,
                'catatan' => $catatan,
                'tanggal_perbaikan' => now(),
            ]);
    }

    /** Shift hanya boleh diambil dari jadwal yang sudah ditetapkan; jangan menebak. */
    private function shiftUntuk(Absensi $absensi, ?string $masuk, ?string $pulang): ?ShiftKerja
    {
        return $absensi->jadwal?->shift;
    }

    /** "07:04" -> "07:04:00"; kosong -> null. */
    private function jam(?string $jam): ?string
    {
        if ($jam === null || trim($jam) === '') {
            return null;
        }
        $jam = trim($jam);

        return strlen($jam) === 5 ? $jam . ':00' : $jam;
    }
}
