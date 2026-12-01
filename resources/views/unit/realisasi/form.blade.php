@extends('layouts.app')

@section('judul', 'Realisasi Lembur')

@section('isi')
@php
    $opsiBulan = collect(range(0, 12))->map(fn ($i) => now()->startOfMonth()->subMonths($i)->format('Y-m'));
    if (request('bulan') && ! $opsiBulan->contains(request('bulan'))) {
        $opsiBulan->push(request('bulan'));
    }
    $opsiBulan = $opsiBulan->sortDesc()->values();

    $kelasStatus = function ($sudahDiisi) {
        return $sudahDiisi ? 'rl-hijau' : 'rl-oranye';
    };
@endphp

<div class="rl-page">

    <!-- Kartu ringkasan (3 kartu) -->
    <section class="rl-stats rl-stats-3">
        <div class="rl-stat">
            <div>
                <div class="rl-stat-angka">{{ $ringkasan['belum'] ?? 0 }}</div>
                <div class="rl-stat-label">Belum Diisi</div>
            </div>
            <div class="rl-stat-ikon">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
            </div>
        </div>
        <div class="rl-stat">
            <div>
                <div class="rl-stat-angka">{{ $ringkasan['sudah'] ?? 0 }}</div>
                <div class="rl-stat-label">Sudah Diisi</div>
            </div>
            <div class="rl-stat-ikon">
                <svg viewBox="0 0 24 24"><path d="M20 11.2V12a8 8 0 1 1-4.7-7.3"/><path d="m8.5 11.5 3 3L21 5"/></svg>
            </div>
        </div>
        <div class="rl-stat">
            <div>
                <div class="rl-stat-angka">{{ \App\Support\Format::jumlahJam((float) ($ringkasan['realisasi'] ?? 0)) }}</div>
                <div class="rl-stat-label">Total Realisasi</div>
            </div>
            <div class="rl-stat-ikon">
                <svg viewBox="0 0 24 24"><path d="M12 20V10"/><path d="M18 20V4"/><path d="M6 20v-4"/></svg>
            </div>
        </div>
    </section>

    <!-- Daftar -->
    <div class="rl-card">
        <div class="rl-kepala">
            <h2 class="rl-judul">Daftar realisasi lembur</h2>
        </div>

        <form method="GET" class="rl-filter">
            <div class="rl-cari">
                <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="7"/><path d="m16 16 4 4"/></svg>
                <input type="search" name="q" value="{{ request('q') }}" placeholder="Cari no. pengajuan...">
            </div>

            <select name="bulan" class="rl-select" onchange="this.form.submit()" aria-label="Bulan">
                <option value="">Semua Bulan</option>
                @foreach ($opsiBulan as $b)
                    <option value="{{ $b }}" @selected(request('bulan') === $b)>{{ \App\Support\Format::bulan($b . '-01') }}</option>
                @endforeach
            </select>

            <select name="status" class="rl-select" onchange="this.form.submit()" aria-label="Status">
                <option value="">Semua Status</option>
                <option value="Disetujui" @selected(request('status') === 'Disetujui')>Belum diisi</option>
                <option value="Selesai" @selected(request('status') === 'Selesai')>Sudah diisi</option>
            </select>
        </form>

        <div class="rl-tabel-bungkus">
            <table class="rl-tabel">
                <thead>
                    <tr>
                        <th style="width: 60px;">No</th>
                        <th>No. Pengajuan</th>
                        <th>Tanggal Lembur</th>
                        <th>Rencana</th>
                        <th>Realisasi</th>
                        <th>Selisih</th>
                        <th>Status</th>
                        <th>Aksi</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($daftar as $r)
                    @php
                        $real = $r->totalJamRealisasi();
                        $rencanaJam = $r->totalJamRencana();
                        $selisih = $real !== null ? ($real - $rencanaJam) : null;
                        $sudahDiisi = $r->status_rencana === 'Selesai' || $real !== null;
                        $nomorBaris = method_exists($daftar, 'firstItem') && $daftar->firstItem() !== null
                            ? $daftar->firstItem() + $loop->index
                            : $loop->index + 1;
                    @endphp
                    <tr>
                        <td>{{ $nomorBaris }}</td>
                        <td class="rl-tebal">{{ $r->no_pengajuan }}</td>
                        <td>{{ \App\Support\Format::tanggal($r->tanggal_lembur) }}</td>
                        <td>{{ \App\Support\Format::jumlahJam($rencanaJam) }}</td>
                        <td>{{ $real !== null ? \App\Support\Format::jumlahJam($real) : '—' }}</td>
                        <td>
                            @if ($selisih === null)
                                —
                            @elseif ((float) $selisih === 0.0)
                                0
                            @else
                                {{ \App\Support\Format::selisihJam($selisih) }}
                            @endif
                        </td>
                        <td>
                            <span class="rl-badge {{ $kelasStatus($sudahDiisi) }}">
                                {{ $sudahDiisi ? 'Sudah diisi' : 'Belum diisi' }}
                            </span>
                        </td>
                        <td>
                            <a class="{{ $real === null ? 'rl-btn-utama rl-btn-aksi' : 'rl-btn-putih' }}" href="{{ route('unit.realisasi.edit', $r) }}">
                                {{ $real === null ? 'Isi Realisasi' : 'Lihat' }}
                            </a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="rl-kosong">Belum ada rencana lembur yang disetujui.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <!-- Paginasi -->
        @if (method_exists($daftar, 'total'))
            @php
                if (method_exists($daftar, 'appends')) {
                    $daftar->appends(request()->query());
                }
            @endphp
            <div class="rl-paginasi">
                <span>
                    @if ($daftar->total() > 0)
                        Menampilkan {{ $daftar->firstItem() }}–{{ $daftar->lastItem() }} dari {{ $daftar->total() }} data
                    @else
                        Tidak ada data
                    @endif
                </span>

                @if (method_exists($daftar, 'hasPages') && $daftar->hasPages())
                    <nav class="rl-paginasi-tombol" role="navigation" aria-label="Halaman">
                        @if ($daftar->onFirstPage())
                            <span class="nonaktif">‹</span>
                        @else
                            <a href="{{ $daftar->previousPageUrl() }}" rel="prev">‹</a>
                        @endif

                        @foreach ($daftar->linkCollection() as $link)
                            @if ($link['url'] === null)
                                @if ($link['label'] === '...')
                                    <span class="nonaktif">...</span>
                                @endif
                            @else
                                @if ($link['active'])
                                    <span class="aktif">{{ $link['label'] }}</span>
                                @else
                                    <a href="{{ $link['url'] }}">{!! $link['label'] == '&laquo; Previous' ? '‹' : ($link['label'] == 'Next &raquo;' ? '›' : $link['label']) !!}</a>
                                @endif
                            @endif
                        @endforeach

                        @if ($daftar->hasMorePages())
                            <a href="{{ $daftar->nextPageUrl() }}" rel="next">›</a>
                        @else
                            <span class="nonaktif">›</span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    </div>
</div>

<style>
.rl-page {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 0 8px 28px;
    box-sizing: border-box;
    color: #111827;
    font-family: 'Segoe UI', Inter, Arial, sans-serif;
}

.rl-page * {
    box-sizing: border-box;
}

.rl-stats {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 16px;
    margin-bottom: 20px;
}

.rl-stats.rl-stats-3 {
    grid-template-columns: repeat(3, minmax(0, 1fr));
}

.rl-stat {
    min-height: 95px;
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    background: #fff;
    border: 1px solid #d0d5dd;
    border-radius: 18px;
    min-width: 0;
}

.rl-stat-angka {
    font-size: clamp(26px, 2vw, 34px);
    font-weight: 600;
    line-height: 1.1;
    margin-bottom: 7px;
    color: #000;
}

.rl-stat-label {
    font-size: 13px;
    color: #344054;
}

.rl-stat-ikon {
    width: 46px;
    height: 46px;
    flex-shrink: 0;
    border-radius: 13px;
    background: #eef2f6;
    display: flex;
    align-items: center;
    justify-content: center;
}

.rl-stat-ikon svg {
    width: 23px;
    height: 23px;
    stroke: #111827;
    stroke-width: 1.8;
    fill: none;
    stroke-linecap: round;
    stroke-linejoin: round;
}

.rl-card {
    background: #fff;
    border: 1px solid #d0d5dd;
    border-radius: 22px;
    padding: 24px 24px 22px;
}

.rl-kepala {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 14px;
    margin-bottom: 20px;
    flex-wrap: wrap;
}

.rl-judul {
    font-size: 20px;
    font-weight: 500;
    margin: 0;
    color: #111;
}

.rl-btn-utama {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 44px;
    padding: 0 24px;
    border: 0;
    border-radius: 11px;
    background: #ff941c;
    color: #fff;
    font-size: 14px;
    font-weight: 500;
    font-family: inherit;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s;
}

.rl-btn-utama:hover {
    background: #e58316;
}

.rl-btn-utama.rl-btn-aksi {
    height: 34px;
    padding: 0 16px;
    border-radius: 9px;
    font-size: 13px;
}

.rl-btn-putih {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 34px;
    padding: 0 16px;
    border: 1px solid #d0d5dd;
    border-radius: 9px;
    background: #fff;
    color: #111827;
    font-size: 13px;
    font-weight: 500;
    font-family: inherit;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s, border-color .2s;
}

.rl-btn-putih:hover {
    background: #f8fafc;
    border-color: #98a2b3;
}

.rl-filter {
    display: flex;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 20px;
}

.rl-cari {
    height: 44px;
    width: 380px;
    max-width: 100%;
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 0 14px;
    border: 1px solid #d0dbea;
    border-radius: 11px;
    background: #fff;
}

.rl-cari svg {
    width: 19px;
    height: 19px;
    flex-shrink: 0;
    stroke: #111827;
    stroke-width: 2;
    fill: none;
    stroke-linecap: round;
}

.rl-cari input {
    width: 100%;
    border: 0;
    outline: 0;
    background: transparent;
    font-size: 14px;
    font-family: inherit;
    color: #344054;
}

.rl-cari input::placeholder {
    color: #98a2b3;
}

.rl-select {
    height: 44px;
    width: 200px;
    padding: 0 42px 0 14px;
    border: 1px solid #d0dbea;
    border-radius: 11px;
    font-size: 14px;
    font-family: inherit;
    color: #111827;
    background: #fff;
    outline: none;
    cursor: pointer;
    -webkit-appearance: none;
    -moz-appearance: none;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23101828' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 16px center;
}

.rl-tabel-bungkus {
    width: 100%;
    overflow-x: auto;
    border: 1px solid #acb1b9;
    border-radius: 10px;
}

.rl-tabel {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
    white-space: nowrap;
}

.rl-tabel thead {
    background: #eef2f6;
}

.rl-tabel th {
    height: 48px;
    padding: 0 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 500;
    color: #111;
}

.rl-tabel td {
    height: 58px;
    padding: 0 16px;
    border-top: 1px solid #d8dee7;
    font-size: 14px;
    color: #111;
}

.rl-tebal {
    font-weight: 500;
}

.rl-kosong {
    text-align: center;
    color: #667085;
    height: 90px !important;
}

.rl-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 4px 14px;
    border-radius: 14px;
    font-size: 12px;
    font-weight: 500;
    white-space: nowrap;
}

.rl-oranye {
    color: #9a4a00;
    background: rgba(255, 207, 172, .55);
}

.rl-hijau {
    color: #16834f;
    background: #e6f4e9;
}

.rl-paginasi {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    margin-top: 20px;
    font-size: 13px;
    color: #667085;
    flex-wrap: wrap;
}

.rl-paginasi-tombol {
    display: flex;
    align-items: center;
    gap: 6px;
}

.rl-paginasi-tombol a,
.rl-paginasi-tombol span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 36px;
    height: 36px;
    padding: 0 8px;
    border: 1px solid #d0d5dd;
    border-radius: 9px;
    background: #fff;
    color: #111827;
    font-size: 13px;
    text-decoration: none;
    transition: .2s;
}

.rl-paginasi-tombol span.aktif {
    background: #ff941c;
    border-color: #ff941c;
    color: #fff;
}

.rl-paginasi-tombol span.nonaktif {
    background: #f8f9fa;
    color: #98a2b3;
    cursor: not-allowed;
}

.rl-paginasi-tombol a:hover {
    background: #f8fafc;
    border-color: #98a2b3;
}

@media (max-width: 1100px) {
    .rl-stats,
    .rl-stats.rl-stats-3 {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 700px) {
    .rl-stats,
    .rl-stats.rl-stats-3 {
        grid-template-columns: 1fr;
    }

    .rl-select {
        width: 100%;
    }
}
</style>
@endsection