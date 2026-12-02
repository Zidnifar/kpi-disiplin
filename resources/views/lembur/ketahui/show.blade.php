@extends('layouts.app')

@section('judul', 'Info Rencana Lembur')

@section('isi')
    @php
        $detailList = $rencana->detail
            ?? ($rencana->rincian
            ?? ($rencana->karyawanLembur
            ?? ($rencana->karyawan_lembur ?? collect())));

        $tanggalDefault = optional($rencana->tanggal_lembur ?? $rencana->tanggal)->format('Y-m-d')
            ?? (string) ($rencana->tanggal_lembur ?? $rencana->tanggal ?? '');
        $jamMulaiDefault = substr((string) ($rencana->jam_mulai ?? '17:00'), 0, 5);
        $jamSelesaiDefault = substr((string) ($rencana->jam_selesai ?? '20:00'), 0, 5);

        $namaPengaju = $rencana->pengaju?->nama_karyawan
            ?? $rencana->pengaju?->karyawan?->nama_karyawan
            ?? $rencana->karyawan?->nama_karyawan
            ?? $rencana->pengaju?->nama_lengkap
            ?? $rencana->pengaju?->nama
            ?? '—';

        $namaUnit = $rencana->departemen?->nama_dept ?? '—';

        $totalJamTampil = method_exists($rencana, 'totalJamRencana')
            ? \App\Support\Format::jumlahJam((float) $rencana->totalJamRencana())
            : \App\Support\Format::jumlahJam((float) ($rencana->total_jam ?? 0));

        $statusRaw = (string) ($rencana->status_rencana ?? '');
        $statusMenungguOperasional = defined(\App\Models\RencanaLembur::class . '::MENUNGGU_OPERASIONAL')
            ? \App\Models\RencanaLembur::MENUNGGU_OPERASIONAL
            : 'Menunggu Operasional Manager';
        $statusMenungguGm = defined(\App\Models\RencanaLembur::class . '::MENUNGGU_GM')
            ? \App\Models\RencanaLembur::MENUNGGU_GM
            : 'Menunggu General Manager';
        $statusDisetujui = defined(\App\Models\RencanaLembur::class . '::DISETUJUI')
            ? \App\Models\RencanaLembur::DISETUJUI
            : 'Disetujui';
        $statusSelesai = defined(\App\Models\RencanaLembur::class . '::SELESAI')
            ? \App\Models\RencanaLembur::SELESAI
            : 'Selesai';

        $bisaDiketahui = $statusRaw === $statusMenungguOperasional;
        $sudahDiketahui = in_array($statusRaw, [$statusMenungguGm, $statusDisetujui, $statusSelesai], true);
        $sudahKeputusan = in_array($statusRaw, [$statusDisetujui, $statusSelesai], true);

        $lebarProgres = match (true) {
            $sudahKeputusan => '75%',
            $sudahDiketahui => '50%',
            $bisaDiketahui => '50%',
            default => '25%',
        };

        $labelStatusAtas = match ($statusRaw) {
            $statusMenungguOperasional => 'Menunggu diketahui',
            $statusMenungguGm => 'Menunggu keputusan',
            $statusDisetujui, $statusSelesai => 'Disetujui',
            default => $bisaDiketahui ? 'Menunggu diketahui' : 'Sudah diketahui',
        };
    @endphp

    <style>
        .lk-crumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 14px;
        }
        .lk-crumb a {
            color: #6b7280;
            text-decoration: none;
        }
        .lk-crumb a:hover {
            color: #ff941c;
        }
        .lk-crumb strong {
            color: #111827;
            font-weight: 600;
        }
        .lk-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .lk-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }
        .lk-card-title {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #111827;
        }
        .lk-badge {
            background: #fef3c7;
            color: #b45309;
            font-size: 12px;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .lk-badge-done {
            background: #dcfce7;
            color: #15803d;
        }
        .lk-info-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .lk-info-label {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 4px;
        }
        .lk-info-val {
            font-size: 14px;
            font-weight: 700;
            color: #111827;
        }
        .lk-table-wrap {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow-x: auto;
        }
        .lk-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13.5px;
        }
        .lk-table thead th {
            background: #f1f5f9;
            color: #111827;
            font-weight: 700;
            text-align: left;
            padding: 11px 14px;
            border-bottom: 1px solid #e5e7eb;
        }
        .lk-table tbody td {
            padding: 11px 14px;
            border-bottom: 1px solid #f1f5f9;
            color: #111827;
            vertical-align: middle;
        }
        .lk-table tbody tr:last-child td {
            border-bottom: none;
        }
        .lk-stepper {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 12px;
            position: relative;
            padding-top: 6px;
        }
        .lk-stepper::before {
            content: "";
            position: absolute;
            top: 22px;
            left: 12.5%;
            right: 12.5%;
            height: 2px;
            background: #e5e7eb;
            z-index: 0;
        }
        .lk-stepper-progress {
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
        .lk-step {
            text-align: center;
            position: relative;
            z-index: 1;
        }
        .lk-step-circle {
            width: 32px;
            height: 32px;
            border-radius: 999px;
            margin: 0 auto 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 13px;
            font-weight: 700;
            background: #f3f4f6;
            color: #6b7280;
            border: 1px solid #d1d5db;
        }
        .lk-step-circle.done,
        .lk-step-circle.current {
            background: #ff941c;
            color: #ffffff;
            border-color: #ff941c;
        }
        .lk-step-title {
            font-size: 13px;
            font-weight: 700;
            color: #111827;
        }
        .lk-step-sub {
            font-size: 12px;
            color: #6b7280;
            margin-top: 2px;
        }
        .lk-actions {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 18px;
        }
        .lk-btn {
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
        .lk-btn-light {
            background: #ffffff;
            color: #111827;
            border-color: #d1d5db;
        }
        .lk-btn-primary {
            background: #ff941c;
            color: #ffffff;
            border-color: #ff941c;
        }
        @media (max-width: 900px) {
            .lk-info-grid,
            .lk-stepper {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
            .lk-stepper::before,
            .lk-stepper-progress {
                display: none;
            }
        }
        @media (max-width: 600px) {
            .lk-info-grid,
            .lk-stepper {
                grid-template-columns: 1fr;
            }
            .lk-stepper::before,
            .lk-stepper-progress {
                display: none;
            }
        }
    </style>

    <nav class="lk-crumb" aria-label="Breadcrumb">
        <a href="{{ route('lembur.ketahui.index') }}">Info Rencana Lembur</a>
        <span>/</span>
        <strong>Detail · {{ $rencana->no_pengajuan }}</strong>
    </nav>

    <div class="lk-card">
        <div class="lk-card-head">
            <h2 class="lk-card-title">Informasi Pengajuan</h2>
            <span class="lk-badge @if ($sudahDiketahui) lk-badge-done @endif">{{ $labelStatusAtas }}</span>
        </div>

        <div class="lk-info-grid">
            <div>
                <div class="lk-info-label">No. Pengajuan</div>
                <div class="lk-info-val">{{ $rencana->no_pengajuan }}</div>
            </div>
            <div>
                <div class="lk-info-label">Diajukan oleh</div>
                <div class="lk-info-val">{{ $namaPengaju }} · {{ $namaUnit }}</div>
            </div>
            <div>
                <div class="lk-info-label">Tanggal &amp; Jam</div>
                <div class="lk-info-val">
                    {{ $tanggalDefault ? \App\Support\Format::tanggal($tanggalDefault) : '—' }}
                    · {{ $jamMulaiDefault }} – {{ $jamSelesaiDefault }}
                </div>
            </div>
            <div>
                <div class="lk-info-label">Total Lembur</div>
                <div class="lk-info-val">{{ $totalJamTampil }} · {{ count($detailList) }} karyawan</div>
            </div>
        </div>
    </div>

    <div class="lk-card">
        <div class="lk-card-head">
            <h2 class="lk-card-title">Daftar karyawan lembur</h2>
        </div>

        <div class="lk-table-wrap">
            <table class="lk-table">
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

    <div class="lk-card">
        <div class="lk-card-head">
            <h2 class="lk-card-title">Alur Persetujuan</h2>
        </div>

        <div class="lk-stepper" style="--progres-lebar: {{ $lebarProgres }};">
            <div class="lk-stepper-progress"></div>

            <div class="lk-step">
                <div class="lk-step-circle done">&#10003;</div>
                <div class="lk-step-title">Diajukan</div>
                <div class="lk-step-sub">{{ $namaPengaju }}</div>
            </div>

            <div class="lk-step">
                <div class="lk-step-circle done">&#10003;</div>
                <div class="lk-step-title">Diperiksa</div>
                <div class="lk-step-sub">Ka. Produksi · Selesai</div>
            </div>

            <div class="lk-step">
                <div class="lk-step-circle {{ $sudahDiketahui ? 'done' : ($bisaDiketahui ? 'current' : '') }}">
                    {!! $sudahDiketahui ? '&#10003;' : '3' !!}
                </div>
                <div class="lk-step-title">Diketahui</div>
                <div class="lk-step-sub">{{ $sudahDiketahui ? 'Sudah diketahui' : 'Menunggu Opr. Manager' }}</div>
            </div>

            <div class="lk-step">
                <div class="lk-step-circle {{ $sudahKeputusan ? 'done' : '' }}">
                    {!! $sudahKeputusan ? '&#10003;' : '4' !!}
                </div>
                <div class="lk-step-title">Keputusan</div>
                <div class="lk-step-sub">General Manager</div>
            </div>
        </div>
    </div>

    <div class="lk-actions">
        <a href="{{ route('lembur.ketahui.index') }}" class="lk-btn lk-btn-light">&larr; Kembali</a>

        @if ($bisaDiketahui)
            <form method="POST" action="{{ route('lembur.ketahui.tandai', $rencana) }}" style="display: inline;">
                @csrf
                <button type="submit" class="lk-btn lk-btn-primary">&#10003; Tandai Sudah Diketahui</button>
            </form>
        @endif
    </div>
@endsection