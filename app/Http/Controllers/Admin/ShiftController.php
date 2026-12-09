<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Absensi;
use App\Models\ShiftKerja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ShiftController extends Controller
{
    /**
     * Halaman daftar shift dan jadwal shift hari ini.
     */
    public function index(Request $request)
    {
        // Gunakan tanggal Indonesia Tengah (WITA).
        // Tidak bergantung pada timezone default server Vercel.
        $tanggalHariIni = now('Asia/Makassar')->toDateString();

        // 1. Daftar Shift Kerja
        $daftar = ShiftKerja::query()
            ->orderBy('jam_mulai')
            ->paginate(15, ['*'], 'shift_page');

        // 2. Statistik Shift
        $totalShift = ShiftKerja::count();

        $totalKaryawanTerjadwal = Absensi::query()
            ->whereDate('tanggal_absen', $tanggalHariIni)
            ->whereNotNull('id_karyawan')
            ->distinct()
            ->count('id_karyawan');

        $totalShiftPagi = ShiftKerja::where(
            'nama_shift',
            'like',
            '%pagi%'
        )->count();

        $totalShiftMalam = ShiftKerja::where(
            'nama_shift',
            'like',
            '%malam%'
        )->count();

        // 3. Jadwal Shift Hari Ini
        // Mengambil data absensi, karyawan, jadwal, dan nama shift.
        $jadwalHariIni = Absensi::with([
                'karyawan',
                'jadwal.shift',
            ])
            ->whereDate('tanggal_absen', $tanggalHariIni)

            // Filter berdasarkan shift jika dipilih.
            ->when($request->filled('filter_shift'), function ($query) use ($request) {
                $query->whereHas('jadwal', function ($subQuery) use ($request) {
                    $subQuery->where('id_shift', $request->input('filter_shift'));
                });
            })

            ->orderBy('id_karyawan')
            ->paginate(10, ['*'], 'jadwal_page')
            ->appends($request->query());

        return view('admin.shift.index', compact(
            'daftar',
            'totalShift',
            'totalKaryawanTerjadwal',
            'totalShiftPagi',
            'totalShiftMalam',
            'jadwalHariIni'
        ));
    }

    /**
     * Form tambah shift.
     */
    public function create()
    {
        return view('admin.shift.form', [
            'shift' => null,
        ]);
    }

    /**
     * Simpan shift baru.
     */
    public function store(Request $request): RedirectResponse
    {
        ShiftKerja::create($this->data($request, null));

        return redirect()
            ->route('admin.shift.index')
            ->with('sukses', 'Shift kerja berhasil ditambahkan.');
    }

    /**
     * Form ubah shift.
     */
    public function edit(ShiftKerja $shift)
    {
        return view('admin.shift.form', [
            'shift' => $shift,
        ]);
    }

    /**
     * Perbarui shift.
     */
    public function update(Request $request, ShiftKerja $shift): RedirectResponse
    {
        $shift->update($this->data($request, $shift));

        return redirect()
            ->route('admin.shift.index')
            ->with('sukses', 'Shift kerja berhasil diperbarui.');
    }

    /**
     * Validasi dan siapkan data shift.
     *
     * @return array<string, mixed>
     */
    private function data(Request $request, ?ShiftKerja $shift): array
    {
        $unik = Rule::unique('shift_kerja', 'kode_shift');

        if ($shift) {
            $unik->ignore($shift->id_shift, 'id_shift');
        }

        $data = $request->validate([
            'kode_shift' => [
                'required',
                'string',
                'max:10',
                $unik,
            ],
            'nama_shift' => [
                'required',
                'string',
                'max:50',
            ],
            'jam_mulai' => [
                'required',
                'date_format:H:i',
            ],
            'jam_selesai' => [
                'required',
                'date_format:H:i',
                'different:jam_mulai',
            ],
            'toleransi_menit' => [
                'required',
                'integer',
                'min:0',
                'max:240',
            ],
            'batas_pulang_awal_menit' => [
                'required',
                'integer',
                'min:0',
                'max:480',
            ],
            'status_shift' => [
                'required',
                Rule::in(['Aktif', 'Nonaktif']),
            ],
        ], [
            'kode_shift.unique' => 'Kode shift sudah dipakai.',
            'jam_selesai.different' => 'Jam pulang harus berbeda dari jam masuk.',
        ]);

        // Tambahkan detik untuk format TIME database.
        $data['jam_mulai'] .= ':00';
        $data['jam_selesai'] .= ':00';

        return $data;
    }
}
