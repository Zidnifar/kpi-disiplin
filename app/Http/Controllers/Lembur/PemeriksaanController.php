<?php

namespace App\Http\Controllers\Lembur;

use App\Http\Controllers\Controller;
use App\Models\Departemen;
use App\Models\RencanaLembur;
use App\Services\LemburService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PemeriksaanController extends Controller
{
    public function index(Request $request)
    {
        $statusAktif = defined(RencanaLembur::class . '::MENUNGGU_PRODUKSI')
            ? RencanaLembur::MENUNGGU_PRODUKSI
            : 'Menunggu Kepala Produksi';

        $statusBerikutnya = defined(RencanaLembur::class . '::MENUNGGU_OPERASIONAL')
            ? RencanaLembur::MENUNGGU_OPERASIONAL
            : 'Menunggu Operasional Manager';

        $semua = RencanaLembur::with(['pengaju', 'departemen'])->get();

        $ringkasan = [
            'menunggu' => $semua->where('status_rencana', $statusAktif)->count(),
            'diperiksa' => $semua->where('status_rencana', '!=', $statusAktif)->count(),
        ];

        $query = RencanaLembur::with(['pengaju', 'departemen', 'detail.karyawan'])
            ->orderByDesc('tanggal_pengajuan');

        $filterStatus = $request->input('status');
        if ($filterStatus === 'menunggu') {
            $query->where('status_rencana', $statusAktif);
        } elseif ($filterStatus === 'diperiksa') {
            $query->where('status_rencana', '!=', $statusAktif);
        }

        if ($request->filled('unit')) {
            $query->where('id_dept', $request->input('unit'));
        }

        if ($request->filled('search')) {
            $cari = trim((string) $request->input('search'));
            $query->where(function ($q) use ($cari) {
                $q->where('no_pengajuan', 'like', "%{$cari}%")
                    ->orWhere('uraian_pekerjaan', 'like', "%{$cari}%");
            });
        }

        $daftar = $query->paginate(10)->withQueryString();
        $rencanaList = $daftar;
        $unit = Departemen::orderBy('nama_dept')->get();

        return view('lembur.periksa.index', compact(
            'daftar',
            'rencanaList',
            'ringkasan',
            'unit',
            'statusAktif',
            'statusBerikutnya'
        ));
    }

    public function show(RencanaLembur $rencana)
    {
        abort_unless($rencana->status_rencana === RencanaLembur::MENUNGGU_PRODUKSI, 404);

        $relasi = ['pengaju', 'departemen'];
        foreach (['detail', 'rincian', 'karyawanLembur', 'karyawan_lembur'] as $namaRelasi) {
            if (method_exists($rencana, $namaRelasi)) {
                $relasi[] = $namaRelasi;
                $relasi[] = $namaRelasi . '.karyawan';
                break;
            }
        }

        $rencana->loadMissing($relasi);

        return view('lembur.periksa.show', compact('rencana'));
    }

    public function update(Request $request, RencanaLembur $rencana)
    {
        $statusAktif = defined(RencanaLembur::class . '::MENUNGGU_PRODUKSI')
            ? RencanaLembur::MENUNGGU_PRODUKSI
            : 'Menunggu Kepala Produksi';

        abort_unless($rencana->status_rencana === $statusAktif, 403);

        $divalidasi = $request->validate([
            'tanggal_lembur' => ['required', 'date'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'jam_selesai' => ['required', 'date_format:H:i'],
            'rincian' => ['nullable', 'array'],
            'rincian.*.jam_mulai' => ['nullable', 'date_format:H:i'],
            'rincian.*.jam_selesai' => ['nullable', 'date_format:H:i'],
            'rincian.*.pekerjaan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($rencana, $divalidasi) {
            $rencana->update([
                'tanggal_lembur' => $divalidasi['tanggal_lembur'],
                'jam_mulai' => $divalidasi['jam_mulai'],
                'jam_selesai' => $divalidasi['jam_selesai'],
            ]);

            $relasiRincian = null;
            foreach (['detail', 'rincian', 'karyawanLembur', 'karyawan_lembur'] as $namaRelasi) {
                if (method_exists($rencana, $namaRelasi)) {
                    $relasiRincian = $namaRelasi;
                    break;
                }
            }

            if ($relasiRincian) {
                foreach ($divalidasi['rincian'] ?? [] as $idDetail => $item) {
                    $detail = $rencana->{$relasiRincian}()->whereKey($idDetail)->first();
                    if ($detail) {
                        $detail->update([
                            'jam_mulai' => $item['jam_mulai'] ?: $divalidasi['jam_mulai'],
                            'jam_selesai' => $item['jam_selesai'] ?: $divalidasi['jam_selesai'],
                            'pekerjaan' => $item['pekerjaan'] ?? $detail->pekerjaan,
                        ]);
                    }
                }
            }
        });

        return back()->with('sukses', 'Pengajuan lembur berhasil diperbarui.');
    }

    public function periksa(Request $request, RencanaLembur $rencana, LemburService $layanan): RedirectResponse
    {
        $data = $request->validate(['catatan' => ['nullable', 'string', 'max:500']]);

        try {
            $layanan->periksa($rencana, $request->user(), $data['catatan'] ?? null);
        } catch (DomainException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return redirect()->route('lembur.periksa.index')
            ->with('sukses', 'Rencana lembur telah selesai diperiksa.');
    }

    public function kembalikan(Request $request, RencanaLembur $rencana, LemburService $layanan): RedirectResponse
    {
        $data = $request->validate([
            'catatan' => ['required', 'string', 'max:500'],
        ], ['catatan.required' => 'Catatan pengembalian wajib diisi.']);

        try {
            $layanan->kembalikan($rencana, $request->user(), $data['catatan']);
        } catch (DomainException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return redirect()->route('lembur.periksa.index')
            ->with('sukses', 'Pengajuan lembur dikembalikan kepada Kepala Unit.');
    }

}