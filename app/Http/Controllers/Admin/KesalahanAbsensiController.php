<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Attendance\AttendanceRules;
use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\ShiftKerja;
use App\Services\AbsensiKoreksiService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class KesalahanAbsensiController extends Controller
{
    public function konfirmasi(Absensi $absensi)
    {
        $absensi->load(['karyawan', 'jadwal.shift', 'kesalahan', 'konfirmasi']);

        return view('admin.kesalahan.konfirmasi', [
            'absensi' => $absensi,
            'statusPilihan' => AttendanceRules::statusPilihan(),
            'shiftPilihan' => ShiftKerja::where('status_shift', 'Aktif')->orderBy('nama_shift')->get(),
            'selesai' => $absensi->kesalahan->isNotEmpty()
                && $absensi->kesalahan->every(fn ($k) => $k->status_perbaikan === 'Selesai'),
        ]);
    }

    public function simpan(Request $request, Absensi $absensi, AbsensiKoreksiService $layanan): RedirectResponse
    {
        $data = $request->validate([
            'status_kehadiran' => ['required', Rule::in(AttendanceRules::statusPilihan())],
            'jam_masuk' => ['nullable', 'date_format:H:i'],
            'jam_pulang' => ['nullable', 'date_format:H:i'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'id_shift' => ['nullable', 'string', 'exists:shift_kerja,id_shift'],
        ], [
            'status_kehadiran.required' => 'Pilih status kehadiran.',
        ]);

        try {
            $layanan->tetapkanStatus(
                $absensi,
                $data['status_kehadiran'],
                $data['jam_masuk'] ?? null,
                $data['jam_pulang'] ?? null,
                $data['catatan'] ?? null,
                $request->user()->id_pengguna,
                $data['id_shift'] ?? null
            );
        } catch (DomainException $e) {
            return back()->withInput()->with('galat', $e->getMessage());
        }

        return redirect()
            ->route('admin.absensi.index', ['bulan' => $absensi->tanggal_absen->format('Y-m')])
            ->with('sukses', 'Status kehadiran berhasil ditetapkan.');
    }
}