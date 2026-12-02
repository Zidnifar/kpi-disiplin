@extends('layouts.app')

@section('judul', 'Persetujuan Lembur')

@section('isi')
    @php
        $detailList = $rencana->detail
            ?? ($rencana->rincian
            ?? ($rencana->karyawanLembur
            ?? ($rencana->karyawan_lembur ?? collect())));

        $tanggalDefault = optional($rencana->tanggal_lembur ?? $rencana->tanggal)->format('Y-m-d')
            ?? (string) ($rencana->tanggal_lembur ?? $rencana->tanggal ?? '');
        $jamMulaiDefault = substr((string) ($rencana->jam_mulai ?? '16:00'), 0, 5);
        $jamSelesaiDefault = substr((string) ($rencana->jam_selesai ?? '20:00'), 0, 5);

        $namaPengaju = $rencana->pengaju?->nama_karyawan
            ?? $rencana->pengaju?->karyawan?->nama_karyawan
            ?? $rencana->karyawan?->nama_karyawan
            ?? $rencana->pengaju?->nama_lengkap
            ?? $rencana->pengaju?->nama
            ?? '—';

        $bagianNama = preg_split('/\s+/', trim($namaPengaju), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if (count($bagianNama) >= 2) {
            $namaSingkatPengaju = $bagianNama[0] . ' ' . mb_substr($bagianNama[count($bagianNama) - 1], 0, 1) . '.';
        } else {
            $namaSingkatPengaju = $namaPengaju;
        }

        $tglAjuanLabel = optional($rencana->tanggal_pengajuan ?? ($tanggalDefault ? \Illuminate\Support\Carbon::parse($tanggalDefault) : null))
            ->translatedFormat('d M');

        $ketDiajukan = $namaPengaju !== '—'
            ? ($namaSingkatPengaju . ($tglAjuanLabel ? ' · ' . $tglAjuanLabel : ''))
            : ('Pengaju' . ($tglAjuanLabel ? ' · ' . $tglAjuanLabel : ''));

        $namaUnit = $rencana->departemen?->nama_dept
            ?? $rencana->unit?->nama_dept
            ?? '—';

        $totalJamTampil = method_exists($rencana, 'totalJamRencana')
            ? \App\Support\Format::jumlahJam((float) $rencana->totalJamRencana())
            : \App\Support\Format::jumlahJam((float) ($rencana->total_jam ?? 0));

        $statusRaw = (string) ($rencana->status_rencana ?? '');
        $statusMenungguGm = defined(\App\Models\RencanaLembur::class . '::MENUNGGU_GM')
            ? \App\Models\RencanaLembur::MENUNGGU_GM
            : 'Menunggu General Manager';
        $statusDisetujui = defined(\App\Models\RencanaLembur::class . '::DISETUJUI')
            ? \App\Models\RencanaLembur::DISETUJUI
            : 'Disetujui';
        $statusSelesai = defined(\App\Models\RencanaLembur::class . '::SELESAI')
            ? \App\Models\RencanaLembur::SELESAI
            : 'Selesai';
        $statusDitolak = defined(\App\Models\RencanaLembur::class . '::DITOLAK')
            ? \App\Models\RencanaLembur::DITOLAK
            : 'Ditolak';

        $bisaDiputuskan = $statusRaw === $statusMenungguGm;
        $sudahDisetujui = in_array($statusRaw, [$statusDisetujui, $statusSelesai], true);
        $sudahDitolak = $statusRaw === $statusDitolak;

        $labelStatusAtas = match (true) {
            $bisaDiputuskan => 'Menunggu keputusan',
            $sudahDisetujui => 'Disetujui',
            $sudahDitolak => 'Ditolak',
            default => $statusRaw ?: 'Menunggu keputusan',
        };

        $lebarProgres = match (true) {
            $sudahDisetujui || $sudahDitolak => '75%',
            $bisaDiputuskan => '50%',
            default => '50%',
        };
    @endphp

    <style>
        .gm-crumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 14px;
        }
        .gm-crumb a {
            color: #6b7280;
            text-decoration: none;
        }
        .gm-crumb a:hover {
            color: #ff941c;
        }
        .gm-crumb strong {
            color: #111827;
            font-weight: 600;
        }
        .gm-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .gm-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }
        .gm-card-title {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #111827;
        }
        .gm-badge {
            background: #fef3c7;
            color: #b45309;
            font-size: 12px;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .gm-badge-ok {
            background: #dcfce7;
            color: #15803d;
        }
        .gm-badge-no {
            background: #fee2e2;
            color: #b91c1c;
        }
        .gm-info-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .gm-info-label {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 4px;
        }
        .gm-info-val {
            font-size: 14px;
            font-weight: 700;
            color: #111827;
        }
        .gm-table-wrap {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow-x: auto;
        }
        .gm-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13.5px;
        }
        .gm-table thead th {
            background: #f1f5f9;
            color: #111827;
            font-weight: 700;
            text-align: left;
            padding: 11px 14px;
            border-bottom: 1px solid #e5e7eb;
        }
        .gm-table tbody td {
            padding: 11px 14px;
            border-bottom: 1px solid #f1f5f9;
            color: #111827;
            vertical-align: middle;
        }
        .gm-table tbody tr:last-child td {
            border-bottom: none;
        }
        .gm-stepper {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            position: relative;
            padding-top: 6px;
        }
        .gm-stepper::before {
            content: "";
            position: absolute;
            top: 22px;
            left: 12.5%;
            right: 12.5%;
            height: 2px;
            background: #e5e7eb;
            z-index: 0;
        }
        .gm-stepper-progress {
            position: absolute;
            top: 22px;
            left: 12.5%;
            width: var(--progres-lebar, 50%);
            max-width: 75%;
            height: 2px;
            background: #ff941c;
            z-index: 0;
            transition: width 0.25s ease;
        }
        .gm-step {
            text-align: center;
            position: relative;
            z-index: 1;
        }
        .gm-step-circle {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            margin: 0 auto 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            background: #ffffff;
            color: #6b7280;
            border: 1.5px solid #d1d5db;
        }
        .gm-step-circle.done {
            background: #ff941c;
            color: #ffffff;
            border-color: #ff941c;
        }
        .gm-step-circle.current {
            background: #ffffff;
            color: #ff941c;
            border-color: #ff941c;
        }
        .gm-step-title {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
        }
        .gm-step-sub {
            font-size: 12px;
            color: #6b7280;
            margin-top: 2px;
        }
        .gm-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 18px;
        }
        .gm-btn {
            display: inline-flex;
            align-items: center;
            gap: 7px;
            padding: 9px 16px;
            border-radius: 8px;
            font-size: 13.5px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            border: 1px solid transparent;
        }
        .gm-btn-light {
            background: #ffffff;
            color: #111827;
            border-color: #d1d5db;
        }
        .gm-btn-danger {
            background: #dc2626;
            color: #ffffff;
            border-color: #dc2626;
        }
        .gm-btn-success {
            background: #16a34a;
            color: #ffffff;
            border-color: #16a34a;
        }
        @media (max-width: 900px) {
            .gm-info-grid,
            .gm-stepper {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .gm-stepper::before,
            .gm-stepper-progress {
                display: none;
            }
        }
        @media (max-width: 600px) {
            .gm-info-grid,
            .gm-stepper {
                grid-template-columns: 1fr;
            }
            .gm-stepper::before,
            .gm-stepper-progress {
                display: none;
            }
        }
    </style>

    <nav class="gm-crumb" aria-label="Breadcrumb">
        <a href="{{ route('lembur.putuskan.index') }}">Persetujuan Lembur</a>
        <span>/</span>
        <strong>Tinjau · {{ $rencana->no_pengajuan }}</strong>
    </nav>

    <div class="gm-card">
        <div class="gm-card-head">
            <h2 class="gm-card-title">Informasi Pengajuan</h2>
            <span class="gm-badge @if ($sudahDisetujui) gm-badge-ok @elseif ($sudahDitolak) gm-badge-no @endif">
                {{ $labelStatusAtas }}
            </span>
        </div>

        <div class="gm-info-grid">
            <div>
                <div class="gm-info-label">No. Pengajuan</div>
                <div class="gm-info-val">{{ $rencana->no_pengajuan }}</div>
            </div>
            <div>
                <div class="gm-info-label">Diajukan oleh</div>
                <div class="gm-info-val">{{ $namaPengaju }} · {{ $namaUnit }}</div>
            </div>
            <div>
                <div class="gm-info-label">Tanggal &amp; Jam</div>
                <div class="gm-info-val">
                    {{ $tanggalDefault ? \App\Support\Format::tanggal($tanggalDefault) : '—' }}
                    · {{ $jamMulaiDefault }} – {{ $jamSelesaiDefault }}
                </div>
            </div>
            <div>
                <div class="gm-info-label">Total Lembur</div>
                <div class="gm-info-val">{{ $totalJamTampil }} · {{ count($detailList) }} karyawan</div>
            </div>
        </div>
    </div>

    <div class="gm-card">
        <div class="gm-card-head">
            <h2 class="gm-card-title">Daftar karyawan lembur</h2>
        </div>

        <div class="gm-table-wrap">
            <table class="gm-table">
                <thead>
                    <tr>
                        <th style="width: 56px;">No</th>
                        <th>Karyawan</th>
                        <th>Jabatan</th>
                        <th>Jam Lembur</th>
                        <th>Pekerjaan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($detailList as $item)
                        @php
                            $kry = $item->karyawan ?? $item;
                            $namaKry = $kry?->nama_karyawan
                                ?? $kry?->nama_lengkap
                                ?? $kry?->nama
                                ?? '—';
                            $jmMulai = substr((string) ($item->jam_mulai ?? $jamMulaiDefault), 0, 5);
                            $jmSelesai = substr((string) ($item->jam_selesai ?? $jamSelesaiDefault), 0, 5);
                        @endphp
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><strong>{{ $namaKry }}</strong></td>
                            <td>{{ $kry?->jabatan?->nama_jabatan ?? ($kry?->jabatan ?? '—') }}</td>
                            <td>{{ $jmMulai }} – {{ $jmSelesai }}</td>
                            <td>{{ $item->pekerjaan ?? ($item->uraian_pekerjaan ?? ($rencana->uraian_pekerjaan ?? '—')) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" style="text-align: center; color: #6b7280; padding: 18px;">
                                Belum ada data karyawan lembur.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="gm-card">
        <div class="gm-card-head">
            <h2 class="gm-card-title">Alur Persetujuan</h2>
        </div>

        <div class="gm-stepper" style="--progres-lebar: {{ $lebarProgres }};">
            <div class="gm-stepper-progress"></div>

            <div class="gm-step">
                <div class="gm-step-circle done">&#10003;</div>
                <div class="gm-step-title">Diajukan</div>
                <div class="gm-step-sub">{{ $ketDiajukan }}</div>
            </div>

            <div class="gm-step">
                <div class="gm-step-circle done">&#10003;</div>
                <div class="gm-step-title">Diperiksa</div>
                <div class="gm-step-sub">Ka. Produksi · Selesai</div>
            </div>

            <div class="gm-step">
                <div class="gm-step-circle done">&#10003;</div>
                <div class="gm-step-title">Diketahui</div>
                <div class="gm-step-sub">Opr. Manager · Selesai</div>
            </div>

            <div class="gm-step">
                <div class="gm-step-circle {{ $sudahDisetujui ? 'done' : 'current' }}">
                    {!! $sudahDisetujui ? '&#10003;' : '4' !!}
                </div>
                <div class="gm-step-title">Keputusan</div>
                <div class="gm-step-sub">
                    @if ($sudahDisetujui)
                        Disetujui
                    @elseif ($sudahDitolak)
                        Ditolak
                    @else
                        Menunggu GM
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="gm-actions">
        <a href="{{ route('lembur.putuskan.index') }}" class="gm-btn gm-btn-light">&larr; Kembali</a>

        @if ($bisaDiputuskan)
            <a href="{{ route('lembur.putuskan.tolak', $rencana) }}" class="gm-btn gm-btn-danger">&times; Tolak</a>

            <form method="POST" action="{{ route('lembur.putuskan.setujui', $rencana) }}" style="display: inline;">
                @csrf
                <button type="submit" class="gm-btn gm-btn-success">&#10003; Setujui</button>
            </form>
        @endif
    </div>
@endsection