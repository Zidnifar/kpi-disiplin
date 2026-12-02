<?php

namespace App\Http\Controllers\K3;

use App\Http\Controllers\Controller;
use App\Models\Karyawan;
use App\Models\PeriodePenilaian;
use App\Services\PelanggaranK3Service;
use App\Support\Format;
use Illuminate\Http\Request;

/** Rekap catatan K3 per karyawan pada satu periode penilaian. */
class RekapController extends Controller
{
    public function __construct(private PelanggaranK3Service $layanan)
    {
    }

    public function index(Request $request)
    {
        $pengguna = $request->user();
        $rentang = $this->layanan->rentang($request->input('periode'));
        $kata = trim((string) $request->input('q', ''));

        $karyawan = Karyawan::with('departemen')
            ->where('status_karyawan', 'Aktif')
            ->when($pengguna->id_karyawan, fn ($q) => $q->where('id_karyawan', '!=', $pengguna->id_karyawan))
            ->when($kata !== '', fn ($q) => $q->where('nama_karyawan', 'like', Format::like($kata)))
            ->orderBy('nama_karyawan')
            ->paginate(15)
            ->withQueryString();

        return view('k3.rekap', [
            'karyawan' => $karyawan,
            'rekap' => $this->layanan->rekapPerKaryawan($rentang['awal'], $rentang['akhir']),
            'periode' => $rentang['periode'],
            'rentang' => $rentang,
            'daftarPeriode' => PeriodePenilaian::orderByDesc('tahun')->orderByDesc('triwulan')->get(),
        ]);
    }
}
