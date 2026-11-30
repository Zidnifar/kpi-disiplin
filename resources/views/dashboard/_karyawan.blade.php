@extends('layouts.app')

@section('title', 'Dashboard Karyawan')
@section('judul', 'Dashboard')

@section('isi')
@php
    $daftarKartu = collect($kartu ?? []);
    $daftarKonfirmasi = collect($extra['konfirmasi_list'] ?? []);
    $riwayatKpi = collect($extra['riwayat_kpi'] ?? []);
    $lemburTerakhir = $extra['lembur'] ?? null;
    $hasilKpi = $extra['hasil'] ?? null;

    if ($riwayatKpi->isEmpty() && $hasilKpi) {
        $riwayatKpi = collect([$hasilKpi]);
    }

    $maxKpi = max(100, (float) ($riwayatKpi->max('nilai_triwulan') ?? 100));

    $statusLembur = $lemburTerakhir->status_rencana ?? '';
    $tahapAktif = match (true) {
        $statusLembur === '' => 0,
        str_contains(strtolower($statusLembur), 'gm') || in_array($statusLembur, ['Disetujui', 'Selesai', 'Ditolak']) => 4,
        str_contains(strtolower($statusLembur), 'operasional') => 3,
        str_contains(strtolower($statusLembur), 'produksi') || str_contains(strtolower($statusLembur), 'ka. produksi') => 2,
        default => 1,
    };

    $langkahAlur = [
        ['no' => 1, 'judul' => 'Diajukan', 'sub' => 'Kepala Unit'],
        ['no' => 2, 'judul' => 'Diperiksa', 'sub' => 'Kepala Produksi'],
        ['no' => 3, 'judul' => 'Diketahui', 'sub' => 'Operasional Manager'],
        ['no' => 4, 'judul' => 'Keputusan', 'sub' => 'General Manager'],
    ];

    $slots = ['TW1', 'TW2', 'TW3', 'TW4'];
    $nilaiMap = [];
    foreach ($riwayatKpi as $idx => $kpi) {
        $labelSlot = 'TW' . ($kpi->periode->triwulan ?? ($idx + 1));
        $nilaiMap[$labelSlot] = (float) ($kpi->nilai_triwulan ?? 0);
    }
    $slotTerakhir = ! empty($nilaiMap) ? array_key_last($nilaiMap) : null;
@endphp

<div class="kry-dash">
    <section class="kry-stats-grid">
        @foreach ($daftarKartu as $item)
            <div class="kartu stat kry-stat-card">
                <div>
                    <div class="stat-angka kry-stat-angka">{{ $item['nilai'] ?? 0 }}</div>
                    <div class="stat-label kry-stat-label">{{ $item['label'] ?? '-' }}</div>
                </div>
                <div class="stat-ikon">
                    @switch($item['ikon'] ?? '')
                        @case('checkc')
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/></svg>
                            @break
                        @case('alert')
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                            @break
                        @case('award')
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="6"/><path d="M15.477 12.89 17 22l-5-3-5 3 1.523-9.11"/></svg>
                            @break
                        @default
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg>
                    @endswitch
                </div>
            </div>
        @endforeach
    </section>

    <section class="kry-mid-grid">
        <div class="kartu kry-panel">
            <div class="kartu-kepala">
                <h2>Perlu Konfirmasi</h2>
            </div>

            <div class="tabel-bungkus kry-tabel-border">
                <table class="tabel kry-tabel">
                    <thead>
                        <tr>
                            <th>Tanggal</th>
                            <th>Shift</th>
                            <th>Masalah</th>
                            <th class="kanan">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($daftarKonfirmasi as $baris)
                            @php
                                $tgl = $baris->tanggal_absen ?? null;
                                $shift = $baris->jadwal?->nama_shift ?? ($baris->jadwal?->shift?->nama_shift ?? '—');
                                $kesalahanPertama = $baris->kesalahan?->first();
                                $masalah = $kesalahanPertama->jenis_kesalahan ?? ($kesalahanPertama->keterangan ?? 'Perlu konfirmasi kehadiran');
                            @endphp
                            <tr>
                                <td>{{ $tgl ? \App\Support\Format::tanggal($tgl) : '—' }}</td>
                                <td>{{ $shift }}</td>
                                <td>{{ $masalah }}</td>
                                <td class="kanan">
                                    <a href="{{ route('saya.konfirmasi') }}" class="tombol tombol-utama tombol-kecil">Konfirmasi</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="kosong">Tidak ada data kehadiran yang perlu dikonfirmasi.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="kartu kry-panel">
            <div class="kartu-kepala">
                <h2>Nilai KPI Triwulan {{ $hasilKpi->periode->tahun ?? now()->year }}</h2>
            </div>

            <div class="kry-chart-wrap">
                <div class="kry-chart-y">
                    <span>100</span>
                    <span>75</span>
                    <span>50</span>
                    <span>25</span>
                    <span>0</span>
                </div>

                <div class="kry-chart-plot">
                    @foreach ($slots as $slot)
                        @php
                            $adaNilai = array_key_exists($slot, $nilaiMap);
                            $skor = $adaNilai ? $nilaiMap[$slot] : 0;
                            $tinggiPersen = $adaNilai ? min(100, max(6, round(($skor / $maxKpi) * 100))) : 0;
                            $isTerbaru = $adaNilai && $slot === $slotTerakhir;
                        @endphp
                        <div class="kry-bar-col">
                            @if ($adaNilai)
                                <div class="kry-bar-val">{{ rtrim(rtrim(number_format($skor, 1, '.', ''), '0'), '.') }}</div>
                                <div class="kry-bar-track">
                                    <div class="kry-bar-fill {{ $isTerbaru ? 'is-active' : '' }}" style="height: {{ $tinggiPersen }}%;"></div>
                                </div>
                            @else
                                <div class="kry-bar-val">&nbsp;</div>
                                <div class="kry-bar-track is-empty">
                                    <div class="kry-bar-placeholder">...</div>
                                </div>
                            @endif
                            <div class="kry-bar-label">{{ $slot }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="kartu kry-panel">
        <div class="kartu-kepala">
            <h2>
                Rencana Lembur Terbaru
                @if ($lemburTerakhir?->no_pengajuan)
                    · {{ $lemburTerakhir->no_pengajuan }}
                @endif
            </h2>
            @if ($lemburTerakhir?->status_rencana)
                <span class="kry-status-pill">{{ $lemburTerakhir->status_rencana }}</span>
            @endif
        </div>

        <div class="kry-stepper">
            @foreach ($langkahAlur as $step)
                @php
                    $isDone = $tahapAktif > $step['no'] || ($step['no'] === 4 && in_array($statusLembur, ['Disetujui', 'Selesai']));
                    $isCurrent = ! $isDone && $tahapAktif === $step['no'];
                @endphp
                <div class="kry-step {{ $isDone ? 'is-done' : ($isCurrent ? 'is-current' : '') }}">
                    <div class="kry-step-circle">
                        @if ($isDone)
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>
                        @else
                            {{ $step['no'] }}
                        @endif
                    </div>
                    <div class="kry-step-title">{{ $step['judul'] }}</div>
                    <div class="kry-step-sub">{{ $step['sub'] }}</div>
                </div>
            @endforeach
        </div>
    </section>

    <section class="kry-bottom-grid">
        <a href="{{ route('saya.konfirmasi') }}" class="kartu kry-shortcut">
            <div class="stat-ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="9 11 12 14 22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
            </div>
            <div>
                <div class="kry-shortcut-title">Konfirmasi Kehadiran</div>
                <div class="kry-shortcut-sub">{{ $daftarKonfirmasi->count() }} data menunggu</div>
            </div>
        </a>

        <a href="{{ route('saya.kehadiran') }}" class="kartu kry-shortcut">
            <div class="stat-ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
            </div>
            <div>
                <div class="kry-shortcut-title">Rincian KPI</div>
                <div class="kry-shortcut-sub">{{ $hasilKpi->periode->nama_periode ?? 'Periode Aktif' }}</div>
            </div>
        </a>

        <a href="{{ route('saya.kehadiran') }}" class="kartu kry-shortcut">
            <div class="stat-ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/></svg>
            </div>
            <div>
                <div class="kry-shortcut-title">Riwayat KPI</div>
                <div class="kry-shortcut-sub">Rekap penilaian karyawan</div>
            </div>
        </a>
    </section>
</div>
@endsection