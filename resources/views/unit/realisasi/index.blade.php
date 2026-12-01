@extends('layouts.app')

@section('judul', 'Realisasi Lembur')

@section('isi')
    <div class="rl-stat-grid">
        @include('partials.stat', ['angka' => $ringkasan['belum'], 'label' => 'Belum Diisi', 'ikon' => 'clock'])
        @include('partials.stat', ['angka' => $ringkasan['sudah'], 'label' => 'Sudah Diisi', 'ikon' => 'checkc'])
        @include('partials.stat', ['angka' => \App\Support\Format::jumlahJam((float) $ringkasan['realisasi']), 'label' => 'Total Realisasi', 'ikon' => 'chart'])
    </div>

    <div class="kartu rl-panel">
        <h2>Daftar realisasi lembur</h2>

        <form method="GET" class="filter-bar rl-filter-bar">
            <div class="rl-search-box">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="search" name="cari" value="{{ request('cari') }}" placeholder="Cari no. pengajuan..." onchange="this.form.submit()">
            </div>

            <select name="bulan" onchange="this.form.submit()">
                <option value="">Semua Bulan</option>
                @foreach (range(1, 12) as $bln)
                    @php
                        $valBln = str_pad((string) $bln, 2, '0', STR_PAD_LEFT);
                        $namaBln = \Illuminate\Support\Carbon::createFromDate(null, $bln, 1)->locale('id')->translatedFormat('F');
                    @endphp
                    <option value="{{ $valBln }}" @selected(request('bulan') === $valBln)>{{ ucfirst($namaBln) }}</option>
                @endforeach
            </select>

            <select name="status" onchange="this.form.submit()">
                <option value="">Semua Status</option>
                <option value="Disetujui" @selected(request('status') === 'Disetujui')>Belum diisi</option>
                <option value="Selesai" @selected(request('status') === 'Selesai')>Sudah diisi</option>
            </select>
        </form>

        <div class="tabel-bungkus rl-tabel-border">
            <table class="tabel rl-tabel">
                <thead>
                    <tr>
                        <th>No</th>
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
                    @forelse ($daftar as $index => $r)
                        @php
                            $real = $r->totalJamRealisasi();
                            $rencanaJam = $r->totalJamRencana();
                            $selisih = $real !== null ? ($real - $rencanaJam) : null;
                            $sudahDiisi = $r->status_rencana === 'Selesai' || $real !== null;
                            $nomorBaris = method_exists($daftar, 'firstItem') && $daftar->firstItem() !== null
                                ? $daftar->firstItem() + $index
                                : $index + 1;
                        @endphp
                        <tr>
                            <td>{{ $nomorBaris }}</td>
                            <td><strong>{{ $r->no_pengajuan }}</strong></td>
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
                                <span class="lencana {{ $sudahDiisi ? 'lencana-hijau' : 'rl-lencana-oranye' }}">
                                    {{ $sudahDiisi ? 'Sudah diisi' : 'Belum diisi' }}
                                </span>
                            </td>
                            <td>
                                <a class="tombol {{ $real === null ? 'tombol-utama' : 'tombol-sekunder' }} tombol-kecil" href="{{ route('unit.realisasi.edit', $r) }}">
                                    {{ $real === null ? 'Isi Realisasi' : 'Lihat' }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="kosong">Belum ada rencana lembur yang disetujui.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if (method_exists($daftar, 'links'))
            <div class="paginasi">
                <div class="paginasi-info">
                    Menampilkan {{ $daftar->firstItem() ?? 0 }}-{{ $daftar->lastItem() ?? 0 }} dari {{ $daftar->total() }} data
                </div>
                <div class="paginasi-tombol">
                    @if ($daftar->onFirstPage())
                        <span class="nonaktif">‹</span>
                    @else
                        <a href="{{ $daftar->previousPageUrl() }}">‹</a>
                    @endif

                    @foreach ($daftar->getUrlRange(1, $daftar->lastPage()) as $page => $url)
                        @if ($page == $daftar->currentPage())
                            <span class="aktif">{{ $page }}</span>
                        @else
                            <a href="{{ $url }}">{{ $page }}</a>
                        @endif
                    @endforeach

                    @if ($daftar->hasMorePages())
                        <a href="{{ $daftar->nextPageUrl() }}">›</a>
                    @else
                        <span class="nonaktif">›</span>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection