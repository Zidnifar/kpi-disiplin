@extends('layouts.app')

@section('judul', 'Pemeriksaan Rencana Lembur')

@section('isi')
    @php
        $detailList = $rencana->rincian
            ?? ($rencana->detail
            ?? ($rencana->karyawanLembur
            ?? ($rencana->karyawan_lembur ?? collect())));

        $tanggalDefault = optional($rencana->tanggal_lembur ?? $rencana->tanggal)->format('Y-m-d')
            ?? (string) ($rencana->tanggal_lembur ?? $rencana->tanggal ?? '');
        $jamMulaiDefault = substr((string) ($rencana->jam_mulai ?? '17:00'), 0, 5);
        $jamSelesaiDefault = substr((string) ($rencana->jam_selesai ?? '20:00'), 0, 5);

        $statusAktif = defined(\App\Models\RencanaLembur::class . '::MENUNGGU_PRODUKSI')
            ? \App\Models\RencanaLembur::MENUNGGU_PRODUKSI
            : 'Menunggu Kepala Produksi';

        $bisaDiperiksa = $rencana->status_rencana === $statusAktif;
    @endphp

    <style>
        .lp-crumb {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 13px;
            color: #6b7280;
            margin-bottom: 14px;
        }
        .lp-crumb a {
            color: #6b7280;
            text-decoration: none;
        }
        .lp-crumb a:hover {
            color: #ff941c;
        }
        .lp-crumb strong {
            color: #111827;
            font-weight: 600;
        }
        .lp-card {
            background: #ffffff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 20px 24px;
            margin-bottom: 18px;
            box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
        }
        .lp-card-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }
        .lp-card-title {
            margin: 0;
            font-size: 17px;
            font-weight: 700;
            color: #111827;
        }
        .lp-badge {
            background: #fef3c7;
            color: #b45309;
            font-size: 12px;
            font-weight: 600;
            padding: 5px 12px;
            border-radius: 999px;
            white-space: nowrap;
        }
        .lp-info-grid {
            display: grid;
            grid-template-columns: repeat(4, minmax(0, 1fr));
            gap: 16px;
        }
        .lp-info-label {
            font-size: 12px;
            color: #6b7280;
            margin-bottom: 4px;
        }
        .lp-info-val {
            font-size: 14px;
            font-weight: 700;
            color: #111827;
        }
        .lp-table-wrap {
            border: 1px solid #e5e7eb;
            border-radius: 10px;
            overflow-x: auto;
        }
        .lp-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 13.5px;
        }
        .lp-table thead th {
            background: #f1f5f9;
            color: #111827;
            font-weight: 700;
            text-align: left;
            padding: 11px 14px;
            border-bottom: 1px solid #e5e7eb;
        }
        .lp-table tbody td {
            padding: 11px 14px;
            border-bottom: 1px solid #f1f5f9;
            color: #111827;
            vertical-align: middle;
        }
        .lp-table tbody tr:last-child td {
            border-bottom: none;
        }
        .lp-edit-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 16px;
        }
        .lp-field label {
            display: block;
            font-size: 12.5px;
            font-weight: 600;
            color: #374151;
            margin-bottom: 6px;
        }
        .lp-input {
            width: 100%;
            border: 1px solid #d1d5db;
            border-radius: 8px;
            padding: 8px 10px;
            font-size: 13px;
            color: #111827;
            background: #ffffff;
        }
        .lp-edit-box {
            display: none;
            margin-top: 16px;
            padding-top: 16px;
            border-top: 1px solid #e5e7eb;
        }
        .lp-edit-box.aktif {
            display: block;
        }
        .lp-actions-bar {
            display: flex;
            align-items: center;
            justify-content: flex-end;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 18px;
        }
        .lp-btn {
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
        .lp-btn-light {
            background: #ffffff;
            color: #111827;
            border-color: #d1d5db;
        }
        .lp-btn-light:hover {
            background: #f9fafb;
        }
        .lp-btn-primary {
            background: #ff941c;
            color: #ffffff;
            border-color: #ff941c;
        }
        .lp-btn-primary:hover {
            background: #ea820c;
        }
        @media (max-width: 900px) {
            .lp-info-grid,
            .lp-edit-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }
        @media (max-width: 600px) {
            .lp-info-grid,
            .lp-edit-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>

    <nav class="lp-crumb" aria-label="Breadcrumb">
        <a href="{{ route('lembur.periksa.index') }}">Pemeriksaan Lembur</a>
        <span>/</span>
        <strong>Periksa · {{ $rencana->no_pengajuan }}</strong>
    </nav>

    <div class="lp-card">
        <div class="lp-card-head">
            <h2 class="lp-card-title">Informasi Pengajuan</h2>
            <span class="lp-badge">{{ $rencana->status_rencana }}</span>
        </div>

        <div class="lp-info-grid">
            <div>
                <div class="lp-info-label">No. Pengajuan</div>
                <div class="lp-info-val">{{ $rencana->no_pengajuan }}</div>
            </div>
            <div>
                <div class="lp-info-label">Diajukan oleh</div>
                <div class="lp-info-val">
                    {{ $rencana->pengaju?->nama_karyawan ?? ($rencana->karyawan?->nama_karyawan ?? '—') }}
                    · {{ $rencana->departemen?->nama_dept ?? ($rencana->unit?->nama_dept ?? '—') }}
                </div>
            </div>
            <div>
                <div class="lp-info-label">Tanggal &amp; Jam</div>
                <div class="lp-info-val">
                    {{ $tanggalDefault ? \App\Support\Format::tanggal($tanggalDefault) : '—' }}
                    · {{ $jamMulaiDefault }} – {{ $jamSelesaiDefault }}
                </div>
            </div>
            <div>
                <div class="lp-info-label">Total Lembur</div>
                <div class="lp-info-val">
                    {{ $rencana->total_jam ?? ($rencana->durasi_jam ?? 0) }} jam · {{ count($detailList) }} karyawan
                </div>
            </div>
        </div>
    </div>

    <div class="lp-card">
        <div class="lp-card-head">
            <h2 class="lp-card-title">Daftar karyawan lembur</h2>
            @if ($bisaDiperiksa)
                <button type="button" class="lp-btn lp-btn-light" onclick="toggleEditLembur()">Edit Pengajuan</button>
            @endif
        </div>

        <div class="lp-table-wrap">
            <table class="lp-table">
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
                            $kry = $item->karyawan ?? null;
                            $jmMulai = substr((string) ($item->jam_mulai ?? $jamMulaiDefault), 0, 5);
                            $jmSelesai = substr((string) ($item->jam_selesai ?? $jamSelesaiDefault), 0, 5);
                        @endphp
                        <tr>
                            <td>{{ $loop->iteration }}</td>
                            <td><strong>{{ $kry?->nama_karyawan ?? '—' }}</strong></td>
                            <td>{{ $kry?->jabatan?->nama_jabatan ?? ($kry?->jabatan ?? '—') }}</td>
                            <td>{{ $jmMulai }} – {{ $jmSelesai }}</td>
                            <td>{{ $item->pekerjaan ?? ($item->uraian_pekerjaan ?? ($rencana->uraian_pekerjaan ?? ($rencana->pekerjaan ?? '—'))) }}</td>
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

        @if ($bisaDiperiksa)
            <div id="form-edit-lembur" class="lp-edit-box @if ($errors->any()) aktif @endif">
                <form method="POST" action="{{ route('lembur.periksa.update', $rencana) }}">
                    @csrf
                    @method('PUT')

                    <div class="lp-edit-grid">
                        <div class="lp-field">
                            <label for="tanggal_lembur">Tanggal Lembur</label>
                            <input id="tanggal_lembur" type="date" name="tanggal_lembur" class="lp-input" value="{{ old('tanggal_lembur', $tanggalDefault) }}" required>
                            @error('tanggal_lembur') <div class="galat">{{ $message }}</div> @enderror
                        </div>
                        <div class="lp-field">
                            <label for="jam_mulai">Jam Mulai</label>
                            <input id="jam_mulai" type="time" name="jam_mulai" class="lp-input" value="{{ old('jam_mulai', $jamMulaiDefault) }}" required>
                            @error('jam_mulai') <div class="galat">{{ $message }}</div> @enderror
                        </div>
                        <div class="lp-field">
                            <label for="jam_selesai">Jam Selesai</label>
                            <input id="jam_selesai" type="time" name="jam_selesai" class="lp-input" value="{{ old('jam_selesai', $jamSelesaiDefault) }}" required>
                            @error('jam_selesai') <div class="galat">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    @if (count($detailList) > 0)
                        <div class="lp-table-wrap" style="margin-bottom: 14px;">
                            <table class="lp-table">
                                <thead>
                                    <tr>
                                        <th style="width: 56px;">No</th>
                                        <th>Karyawan</th>
                                        <th style="width: 140px;">Jam Mulai</th>
                                        <th style="width: 140px;">Jam Selesai</th>
                                        <th>Pekerjaan</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($detailList as $item)
                                        @php
                                            $detailId = $item->getKey();
                                            $kry = $item->karyawan ?? null;
                                            $jmMulai = substr((string) ($item->jam_mulai ?? $jamMulaiDefault), 0, 5);
                                            $jmSelesai = substr((string) ($item->jam_selesai ?? $jamSelesaiDefault), 0, 5);
                                            $pekerjaanVal = $item->pekerjaan ?? ($item->uraian_pekerjaan ?? ($rencana->uraian_pekerjaan ?? ($rencana->pekerjaan ?? '')));
                                        @endphp
                                        <tr>
                                            <td>{{ $loop->iteration }}</td>
                                            <td><strong>{{ $kry?->nama_karyawan ?? '—' }}</strong></td>
                                            <td>
                                                <input type="time" name="rincian[{{ $detailId }}][jam_mulai]" class="lp-input" value="{{ old("rincian.{$detailId}.jam_mulai", $jmMulai) }}">
                                            </td>
                                            <td>
                                                <input type="time" name="rincian[{{ $detailId }}][jam_selesai]" class="lp-input" value="{{ old("rincian.{$detailId}.jam_selesai", $jmSelesai) }}">
                                            </td>
                                            <td>
                                                <input type="text" name="rincian[{{ $detailId }}][pekerjaan]" class="lp-input" value="{{ old("rincian.{$detailId}.pekerjaan", $pekerjaanVal) }}" placeholder="Uraian pekerjaan">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div style="display: flex; justify-content: flex-end; gap: 8px;">
                        <button type="button" class="lp-btn lp-btn-light" onclick="toggleEditLembur()">Batal</button>
                        <button type="submit" class="lp-btn lp-btn-primary">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        @endif
    </div>

    <div class="lp-actions-bar">
        <a href="{{ route('lembur.periksa.index') }}" class="lp-btn lp-btn-light">&larr; Kembali</a>

        @if ($bisaDiperiksa)
            <form method="POST" action="{{ route('lembur.periksa.periksa', $rencana) }}" style="display: inline;">
                @csrf
                <button type="submit" class="lp-btn lp-btn-primary"><x-icon nama="check" :ukuran="18" /> Selesai Diperiksa</button>
            </form>
        @endif
    </div>

    <script>
        function toggleEditLembur() {
            const box = document.getElementById('form-edit-lembur');
            if (box) {
                box.classList.toggle('aktif');
            }
        }
    </script>
@endsection