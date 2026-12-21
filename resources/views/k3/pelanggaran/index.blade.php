
@extends('layouts.app')

@section('title', 'Riwayat Pelanggaran')
@section('judul', 'Riwayat Pelanggaran')

@section('isi')
@include('k3._gaya')

<style>
    /* Ikon kartu statistik mengikuti Dashboard K3 */
    .k3-page .k3-stat-ikon {
        background: #eef2f6 !important;
        color: #111827 !important;
        border-color: #eef2f6 !important;
    }

    .k3-page .k3-stat-ikon svg {
        color: #111827 !important;
        stroke: #111827 !important;
    }

    /* Area filter mengikuti halaman Data Karyawan */
    .k3-filter-area {
        padding: 7px 23px 19px;
    }

    .k3-filter-form {
        display: flex;
        align-items: center;
        gap: 16px;
    }

    .k3-search-box {
        height: 44px;
        width: 380px;
        border: 1px solid #d0dbea;
        border-radius: 11px;
        display: flex;
        align-items: center;
        padding: 0 13px;
        flex-shrink: 0;
        background: #fff;
    }

    .k3-search-box svg {
        width: 19px;
        height: 19px;
        color: #101828;
        flex-shrink: 0;
        margin-right: 10px;
    }

    .k3-search-box input {
        width: 100%;
        border: 0;
        outline: 0;
        font-size: 14px;
        color: #344054;
        background: transparent;
    }

    .k3-search-box input::placeholder {
        color: #98a2b3;
    }

    .k3-select-wrapper {
        position: relative;
        display: inline-block;
        width: 200px;
    }

    .k3-select-wrapper select {
        height: 44px;
        width: 100%;
        border: 1px solid #d0dbea;
        border-radius: 11px;
        padding: 0 42px 0 14px;
        background-color: #fff;
        color: #101828;
        font-size: 14px;
        outline: none;
        cursor: pointer;
        -webkit-appearance: none;
        -moz-appearance: none;
        appearance: none;
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23101828' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
        background-repeat: no-repeat;
        background-position: right 16px center;
    }

    .k3-select-wrapper select:focus,
    .k3-search-box:focus-within {
        border-color: #98a2b3;
    }

    /* Tampilan responsif */
    @media (max-width: 1000px) {
        .k3-filter-form {
            flex-wrap: wrap;
        }

        .k3-search-box {
            width: 100%;
        }

        .k3-select-wrapper {
            flex: 1;
            min-width: 180px;
        }
    }

    @media (max-width: 480px) {
        .k3-select-wrapper {
            width: 100%;
            flex: 1 1 100%;
        }
    }
</style>

@php
    $labelPeriode = $periode?->nama_periode ?? 'Triwulan berjalan';

    $kartu = [
        [
            'label' => 'Pelanggaran · ' . $labelPeriode,
            'nilai' => $ringkasan['total'],
            'ikon' => 'alert'
        ],
        [
            'label' => 'Karyawan Terdampak',
            'nilai' => $ringkasan['karyawan'],
            'ikon' => 'users'
        ],
        [
            'label' => 'Total Poin Pengurang',
            'nilai' => $ringkasan['poin'],
            'ikon' => 'chart'
        ],
        [
            'label' => 'Dicatat oleh Saya',
            'nilai' => $ringkasan['saya'],
            'ikon' => 'clipboard'
        ],
    ];
@endphp

<div class="k3-page">

    {{-- Kartu Ringkasan Statistik --}}
    <section class="k3-stats">
        @foreach ($kartu as $k)
            <div class="k3-card k3-stat">
                <div>
                    <div class="k3-stat-num">{{ $k['nilai'] }}</div>
                    <div class="k3-stat-label">{{ $k['label'] }}</div>
                </div>

                <div class="k3-stat-ikon">
                    <x-icon :nama="$k['ikon']" :ukuran="24" />
                </div>
            </div>
        @endforeach
    </section>

    {{-- Daftar Pelanggaran --}}
    <div class="k3-card">

        <div class="k3-card-head">
            <h2>Daftar pelanggaran K3 dan surat peringatan</h2>

            <a href="{{ route('k3.pelanggaran.create') }}"
               class="k3-btn k3-btn-utama">
                <x-icon nama="plus" :ukuran="18" />
                Catat pelanggaran
            </a>
        </div>

        {{-- Filter Pencarian dan Dropdown --}}
        <div class="k3-filter-area">
            <form method="GET"
                  action="{{ route('k3.pelanggaran.index') }}"
                  class="k3-filter-form">

                {{-- Pencarian --}}
                <div class="k3-search-box">
                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="2"
                         stroke-linecap="round">
                        <circle cx="11" cy="11" r="7"/>
                        <path d="m16 16 4 4"/>
                    </svg>

                    <input
                        type="search"
                        name="q"
                        placeholder="Cari nama karyawan..."
                        value="{{ request('q') }}"
                    >
                </div>

                {{-- Dropdown Periode --}}
                <div class="k3-select-wrapper">
                    <select name="periode" onchange="this.form.submit()">
                        @forelse ($daftarPeriode as $p)
                            <option
                                value="{{ $p->id_periode }}"
                                @selected($periode?->id_periode === $p->id_periode)>
                                {{ $p->nama_periode }}
                            </option>
                        @empty
                            <option value="">Triwulan berjalan</option>
                        @endforelse
                    </select>
                </div>

                {{-- Dropdown Jenis Pelanggaran --}}
                <div class="k3-select-wrapper">
                    <select name="indikator" onchange="this.form.submit()">
                        <option value="">Semua Jenis Pelanggaran</option>

                        @foreach ($daftarIndikator as $i)
                            <option
                                value="{{ $i->id_indikator }}"
                                @selected(request('indikator') === $i->id_indikator)>
                                {{ $i->kode_indikator }} — {{ $i->nama_indikator }}
                            </option>
                        @endforeach
                    </select>
                </div>

            </form>
        </div>

        {{-- Tabel Pelanggaran --}}
        <div class="k3-table-wrap">
            <table class="k3-table">
                <thead>
                    <tr>
                        <th class="tengah" style="width:56px">No</th>
                        <th>Tanggal</th>
                        <th>Karyawan</th>
                        <th>Jenis pelanggaran</th>
                        <th class="kanan">Poin</th>
                        <th>Keterangan</th>
                        <th>Dicatat oleh</th>
                        <th class="kanan">Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($daftar as $i => $p)
                        @php
                            $milik = $p->id_pencatat === $pengguna->id_pengguna;
                            $kunci = isset($terkunci[$p->id_pelanggaran]);
                            $kode = $p->indikator->kode_indikator ?? '';
                        @endphp

                        <tr>
                            <td class="tengah" style="color:#667085">
                                {{ $daftar->firstItem() + $i }}
                            </td>

                            <td style="white-space:nowrap">
                                {{ \App\Support\Format::tanggal($p->tanggal_pelanggaran) }}
                            </td>

                            <td>
                                <strong>
                                    {{ $p->karyawan->nama_karyawan ?? '—' }}
                                </strong>

                                <span class="k3-sub">
                                    {{ $p->karyawan->departemen->nama_dept ?? '—' }}
                                </span>
                            </td>

                            <td>
                                <span class="k3-pill {{ \App\Support\Format::kelasKeparahanK3($kode) }}">
                                    {{ $kode }}
                                </span>

                                <span class="k3-sub">
                                    {{ $p->indikator->nama_indikator ?? '—' }}
                                </span>
                            </td>

                            <td class="kanan k3-poin">
                                −{{ (int) ($p->indikator->bobot_poin ?? 0) }}
                            </td>

                            <td>
                                <div class="k3-ket" title="{{ $p->keterangan }}">
                                    {{ $p->keterangan ?: '—' }}
                                </div>
                            </td>

                            <td>
                                {{ $p->pencatat?->namaTampil() ?? '—' }}
                            </td>

                            <td>
                                <div class="k3-aksi">
                                    @if ($kunci)

                                        <span class="k3-pill k3-pill-abu"
                                              title="Nilai KPI periode ini sudah divalidasi admin">
                                            Terkunci
                                        </span>

                                    @elseif ($milik)

                                        <a href="{{ route('k3.pelanggaran.edit', $p) }}"
                                           class="k3-btn k3-btn-garis k3-btn-kecil">
                                            Ubah
                                        </a>

                                        <form method="POST"
                                              action="{{ route('k3.pelanggaran.destroy', $p) }}"
                                              onsubmit="return confirm('Hapus catatan pelanggaran ini? Nilai kedisiplinan karyawan akan ikut berubah.')">

                                            @csrf
                                            @method('DELETE')

                                            <button type="submit"
                                                    class="k3-btn k3-btn-bahaya k3-btn-kecil">
                                                Hapus
                                            </button>
                                        </form>

                                    @else

                                        <span class="k3-sub" style="margin:0">
                                            —
                                        </span>

                                    @endif
                                </div>
                            </td>
                        </tr>

                    @empty

                        <tr>
                            <td colspan="8" class="k3-kosong">
                                Belum ada pelanggaran yang dicatat pada periode ini.
                            </td>
                        </tr>

                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- Pagination --}}
        <div class="k3-pagin">
            {{ $daftar->links() }}
        </div>

    </div>
</div>
@endsection
