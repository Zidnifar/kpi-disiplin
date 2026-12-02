<?php

namespace App\Http\Controllers\Lembur;

use App\Http\Controllers\Controller;
use App\Models\RencanaLembur;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PemeriksaanController extends Controller
{
    public function show(RencanaLembur $rencana)
    {
        $rencana->loadMissing(['pengaju', 'departemen', 'details.karyawan']);

        return view('lembur.periksa.show', compact('rencana'));
    }

    public function update(Request $request, RencanaLembur $rencana)
    {
        abort_unless($rencana->status_rencana === RencanaLembur::MENUNGGU_PRODUKSI, 403);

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

            foreach ($divalidasi['rincian'] ?? [] as $idDetail => $item) {
                $detail = $rencana->details()->whereKey($idDetail)->first();
                if ($detail) {
                    $detail->update([
                        'jam_mulai' => $item['jam_mulai'] ?: $divalidasi['jam_mulai'],
                        'jam_selesai' => $item['jam_selesai'] ?: $divalidasi['jam_selesai'],
                        'pekerjaan' => $item['pekerjaan'] ?? $detail->pekerjaan,
                    ]);
                }
            }
        });

        return back()->with('sukses', 'Pengajuan lembur berhasil diperbarui.');
    }

    public function periksa(RencanaLembur $rencana)
    {
        abort_unless($rencana->status_rencana === RencanaLembur::MENUNGGU_PRODUKSI, 403);

        $rencana->update([
            'status_rencana' => RencanaLembur::MENUNGGU_VALIDASI ?? 'Menunggu validasi',
            'diperiksa_pada' => now(),
        ]);

        return redirect()->route('lembur.periksa.index')
            ->with('sukses', 'Rencana lembur telah selesai diperiksa.');
    }
}