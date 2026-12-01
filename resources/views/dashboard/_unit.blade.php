@extends('layouts.app')

@section('title', 'Dashboard Kepala Unit')
@section('judul', 'Dashboard')

@section('isi')
@php
    $daftarKartu = collect($kartu ?? []);
    $periodeKpi = $extra['periode'] ?? null;
    $ringkasanUnit = is_array($extra['ringkasan'] ?? null) ? $extra['ringkasan'] : [];
    $sebaran = is_array($ringkasanUnit['sebaran'] ?? null) ? $ringkasanUnit['sebaran'] : [];
    $rataUnit = $ringkasanUnit['rata'] ?? null;
    $lemburDraf = collect($extra['lembur_draf'] ?? []);

    $jmlBelumPeriksa = 0;
    $jmlRealisasi = 0;
    $jmlDraf = 0;
    $jmlKonfirmasi = 0;

    foreach ($tugas ?? [] as $t) {
        $teks = strtolower((string) ($t['teks'] ?? ''));
        $jml = (int) ($t['jumlah'] ?? 0);
        if (str_contains($teks, 'pemeriksaan')) {
            $jmlBelumPeriksa = $jml;
        } elseif (str_contains($teks, 'realisasi')) {
            $jmlRealisasi = $jml;
        } elseif (str_contains($teks, 'draf') || str_contains($teks, 'dikembalikan')) {
            $jmlDraf = $jml;
        } elseif (str_contains($teks, 'konfirmasi')) {
            $jmlKonfirmasi = $jml;
        }
    }

    $lemburPertama = $lemburDraf->first();
    $labelPeriodeSingkat = $periodeKpi?->nama_periode ?? 'Periode Aktif';

    $barisTindakan = [
        [
            'tugas' => 'Periksa hasil KPI',
            'keterangan' => $jmlBelumPeriksa . ' karyawan · ' . $labelPeriodeSingkat,
            'tombol' => 'Periksa',
            'kelas' => 'tombol-utama',
            'url' => \Illuminate\Support\Facades\Route::has('unit.kpi.pemeriksaan') ? route('unit.kpi.pemeriksaan') : '#',
        ],
        [
            'tugas' => 'Isi realisasi lembur',
            'keterangan' => $jmlRealisasi . ' pengajuan belum diisi',
            'tombol' => 'Isi',
            'kelas' => 'tombol-utama',
            'url' => \Illuminate\Support\Facades\Route::has('unit.realisasi.index') ? route('unit.realisasi.index') : '#',
        ],
        [
            'tugas' => 'Ajukan rencana lembur',
            'keterangan' => $lemburPertama
                ? ($lemburPertama->no_pengajuan . ' (' . $lemburPertama->status_rencana . ')')
                : ($jmlDraf > 0 ? $jmlDraf . ' rencana perlu diproses' : 'Tidak ada draf tertunda'),
            'tombol' => 'Ajukan',
            'kelas' => 'tombol-utama',
            'url' => \Illuminate\Support\Facades\Route::has('unit.lembur.index') ? route('unit.lembur.index') : '#',
        ],
        [
            'tugas' => 'Konfirmasi kehadiran saya',
            'keterangan' => $jmlKonfirmasi . ' data belum dikonfirmasi',
            'tombol' => 'Buka',
            'kelas' => 'tombol-sekunder',
            'url' => \Illuminate\Support\Facades\Route::has('saya.konfirmasi') ? route('saya.konfirmasi') : '#',
        ],
    ];

    $kategoriKpi = [
        ['label' => 'Sangat Baik', 'warna' => 'is-hijau', 'jumlah' => (int) ($sebaran['Sangat Baik'] ?? 0)],
        ['label' => 'Baik', 'warna' => 'is-biru', 'jumlah' => (int) ($sebaran['Baik'] ?? 0)],
        ['label' => 'Cukup', 'warna' => 'is-oranye', 'jumlah' => (int) ($sebaran['Cukup'] ?? 0)],
        ['label' => 'Kurang', 'warna' => 'is-merah', 'jumlah' => (int) ($sebaran['Kurang'] ?? 0)],
    ];

    $totalKategori = max(1, collect($kategoriKpi)->sum('jumlah'));
@endphp

<div class="ku-dash">
    <section class="ku-stats-grid">
        @foreach ($daftarKartu as $item)
            <div class="kartu stat ku-stat-card">
                <div>
                    <div class="stat-angka ku-stat-angka">{{ $item['nilai'] ?? 0 }}</div>
                    <div class="stat-label ku-stat-label">{{ $item['label'] ?? '-' }}</div>
                </div>
                <div class="stat-ikon">
                    @switch($item['ikon'] ?? '')
                        @case('users')
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                            @break
                        @case('checkc')
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="m8.5 12.5 2.5 2.5 4.5-5"/></svg>
                            @break
                        @case('chart')
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/></svg>
                            @break
                        @default
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><polyline points="12 7 12 12 15.5 14"/></svg>
                    @endswitch
                </div>
            </div>
        @endforeach
    </section>

    <section class="ku-mid-grid">
        <div class="kartu ku-panel ku-grid-cell">
            <div class="kartu-kepala">
                <h2>Perlu Tindakan</h2>
            </div>

            <div class="tabel-bungkus ku-tabel-border">
                <table class="tabel ku-tabel">
                    <thead>
                        <tr>
                            <th>Tugas</th>
                            <th>Keterangan</th>
                            <th class="kanan">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($barisTindakan as $row)
                            <tr>
                                <td><strong>{{ $row['tugas'] }}</strong></td>
                                <td>{{ $row['keterangan'] }}</td>
                                <td class="kanan">
                                    <a href="{{ $row['url'] }}" class="tombol tombol-kecil {{ $row['kelas'] }}">{{ $row['tombol'] }}</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="kartu ku-panel ku-grid-cell">
            <div class="ku-panel-head-col">
                <h2>Kategori KPI Unit</h2>
                <span class="redup">{{ $periodeKpi->nama_periode ?? 'Periode Aktif' }}</span>
            </div>

            <div class="ku-cat-list">
                @foreach ($kategoriKpi as $kat)
                    @php
                        $persen = $kat['jumlah'] > 0 ? min(100, max(8, round(($kat['jumlah'] / $totalKategori) * 100))) : 0;
                    @endphp
                    <div class="ku-cat-row">
                        <span class="ku-cat-name">{{ $kat['label'] }}</span>
                        <div class="ku-cat-track">
                            <div class="ku-cat-fill {{ $kat['warna'] }}" style="width: {{ $persen }}%;"></div>
                        </div>
                        <span class="ku-cat-count">{{ $kat['jumlah'] }} org</span>
                    </div>
                @endforeach
            </div>

            <div class="ku-cat-avg">
                Rata-rata unit: <strong>{{ $rataUnit !== null ? \App\Support\Format::nilai($rataUnit) : '—' }}</strong>
            </div>
        </div>
    </section>

    <section class="ku-bottom-grid">
        <a href="{{ \Illuminate\Support\Facades\Route::has('unit.lembur.create') ? route('unit.lembur.create') : (\Illuminate\Support\Facades\Route::has('unit.lembur.index') ? route('unit.lembur.index') : '#') }}" class="kartu ku-shortcut ku-grid-cell">
            <div class="stat-ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
            </div>
            <div>
                <div class="ku-shortcut-title">Ajukan Rencana Lembur</div>
                <div class="ku-shortcut-sub">Buat pengajuan baru</div>
            </div>
        </a>

        <a href="{{ \Illuminate\Support\Facades\Route::has('unit.realisasi.index') ? route('unit.realisasi.index') : '#' }}" class="kartu ku-shortcut ku-grid-cell">
            <div class="stat-ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
            </div>
            <div>
                <div class="ku-shortcut-title">Isi Realisasi Lembur</div>
                <div class="ku-shortcut-sub">{{ $jmlRealisasi }} menunggu diisi</div>
            </div>
        </a>

        <a href="{{ \Illuminate\Support\Facades\Route::has('laporan.kpi') ? route('laporan.kpi') : (\Illuminate\Support\Facades\Route::has('unit.kpi.pemeriksaan') ? route('unit.kpi.pemeriksaan') : '#') }}" class="kartu ku-shortcut ku-grid-cell">
            <div class="stat-ikon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/></svg>
            </div>
            <div>
                <div class="ku-shortcut-title">Cetak Laporan KPI</div>
                <div class="ku-shortcut-sub">Triwulan / Semester</div>
            </div>
        </a>
    </section>
</div>
@endsection