<?php

namespace App\Http\Controllers\Unit;

use App\Http\Controllers\Concerns\LingkupKaryawan;
use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Support\Format;
use Illuminate\Http\Request;

class KaryawanController extends Controller
{
    use LingkupKaryawan;

    public function index(Request $request)
    {
        // Ambil data Kepala Unit yang sedang login
        $saya = $this->karyawanSaya();

        // Pastikan Kepala Unit memiliki departemen
        abort_if(
            empty($saya->id_dept),
            403,
            'Akun Kepala Unit belum terhubung dengan departemen.'
        );

        $idDept = $saya->id_dept;
        $departemen = $saya->departemen;

        // Semua query dibatasi berdasarkan departemen Kepala Unit
        $dasar = Karyawan::with(['departemen', 'pengguna'])
            ->where('id_dept', $idDept);

        // Ambil seluruh karyawan dalam departemen untuk ringkasan
        $semuaUnit = (clone $dasar)->get();

        $ringkasan = [
            'total' => $semuaUnit->count(),
            'aktif' => $semuaUnit
                ->where('status_karyawan', 'Aktif')
                ->count(),
            'nonaktif' => $semuaUnit
                ->where('status_karyawan', '!=', 'Aktif')
                ->count(),
        ];

        // Daftar jabatan untuk filter
        $jabatanPilihan = $semuaUnit
            ->pluck('jabatan')
            ->filter()
            ->unique()
            ->sort()
            ->values();

        // Pencarian nama, NIP, nomor HP, atau email
        $kata = trim(
            (string) (
                $request->input('cari')
                ?? $request->input('q')
                ?? ''
            )
        );

        $karyawan = (clone $dasar)
            ->when($kata !== '', function ($q) use ($kata) {
                $pola = Format::like($kata);

                $q->where(function ($w) use ($pola) {
                    $w->where('nama_karyawan', 'like', $pola)
                        ->orWhere('nip', 'like', $pola)
                        ->orWhere('no_hp', 'like', $pola)
                        ->orWhere('email', 'like', $pola);
                });
            })
            ->when(
                $request->filled('jabatan'),
                fn ($q) => $q->where(
                    'jabatan',
                    $request->input('jabatan')
                )
            )
            ->when(
                $request->filled('status'),
                fn ($q) => $q->where(
                    'status_karyawan',
                    $request->input('status')
                )
            )
            ->orderBy('nama_karyawan')
            ->paginate(7)
            ->withQueryString();

        return view('unit.karyawan', [
            'karyawan' => $karyawan,
            'departemen' => $departemen,
            'ringkasan' => $ringkasan,
            'jabatanPilihan' => $jabatanPilihan,
        ]);
    }

    public function show(Karyawan $karyawan)
    {
        $saya = $this->karyawanSaya();

        abort_if(
            empty($saya->id_dept),
            403,
            'Akun Kepala Unit belum terhubung dengan departemen.'
        );

        // Cegah Kepala Unit membuka data departemen lain
        abort_if(
            (string) $karyawan->id_dept !== (string) $saya->id_dept,
            403,
            'Data karyawan berada di luar departemen Anda.'
        );

        $karyawan->load(['departemen', 'pengguna']);

        return view('unit.karyawan.show', [
            'karyawan' => $karyawan,
        ]);
    }
}
