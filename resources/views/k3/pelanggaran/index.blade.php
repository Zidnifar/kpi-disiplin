@extends('layouts.app')

@section('title', 'Riwayat Pelanggaran')
@section('judul', 'Riwayat Pelanggaran')

@section('isi')
@include('k3._gaya')
@php
    $labelPeriode = $periode?->nama_periode ?? 'Triwulan berjalan';
    $kartu = [
        ['label' => 'Pelanggaran · ' . $labelPeriode, 'nilai' => $ringkasan['total'], 'ikon' => 'alert'],
        ['label' => 'Karyawan Terdampak', 'nilai' => $ringkasan['karyawan'], 'ikon' => 'users'],
        ['label' => 'Total Poin Pengurang', 'nilai' => $ringkasan['poin'], 'ikon' => 'chart'],
        ['label' => 'Dicatat oleh Saya', 'nilai' => $ringkasan['saya'], 'ikon' => 'clipboard'],
    ];
@endphp

<div class="k3-page">
    <section class="k3-stats">
        @foreach ($kartu as $k)
            <div class="k3-card k3-stat">
                <div>
                    <div class="k3-stat-num">{{ $k['nilai'] }}</div>
                    <div class="k3-stat-label">{{ $k['label'] }}</div>
                </div>
                <div class="k3-stat-ikon"><x-icon :nama="$k['ikon']" :ukuran="24" /></div>
            </div>
        @endforeach
    </section>

    <div class="k3-card">
        <div class="k3-card-head">
            <h2>Daftar pelanggaran K3 dan surat peringatan</h2>
            <a href="{{ route('k3.pelanggaran.create') }}" class="k3-btn k3-btn-utama"><x-icon nama="plus" :ukuran="18" /> Catat pelanggaran</a>
        </div>

        <form method="GET" action="{{ route('k3.pelanggaran.index') }}" class="k3-filter">
            <select name="periode" class="k3-select" onchange="this.form.submit()" aria-label="Periode">
                @forelse ($daftarPeriode as $p)
                    <option value="{{ $p->id_periode }}" @selected($periode?->id_periode === $p->id_periode)>{{ $p->nama_periode }}</option>
                @empty
                    <option value="">Triwulan berjalan</option>
                @endforelse
            </select>
            <select name="indikator" class="k3-select" onchange="this.form.submit()" aria-label="Jenis pelanggaran">
                <option value="">Semua jenis</option>
                @foreach ($daftarIndikator as $i)
                    <option value="{{ $i->id_indikator }}" @selected(request('indikator') === $i->id_indikator)>{{ $i->kode_indikator }} — {{ $i->nama_indikator }}</option>
                @endforeach
            </select>
            <input type="text" name="q" class="k3-input" value="{{ request('q') }}" placeholder="Cari nama karyawan" style="min-width:220px">
            <button type="submit" class="k3-btn k3-btn-garis"><x-icon nama="search" :ukuran="17" /> Cari</button>
        </form>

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
                        <td class="tengah" style="color:#667085">{{ $daftar->firstItem() + $i }}</td>
                        <td style="white-space:nowrap">{{ \App\Support\Format::tanggal($p->tanggal_pelanggaran) }}</td>
                        <td>
                            <strong>{{ $p->karyawan->nama_karyawan ?? '—' }}</strong>
                            <span class="k3-sub">{{ $p->karyawan->departemen->nama_dept ?? '—' }}</span>
                        </td>
                        <td>
                            <span class="k3-pill {{ \App\Support\Format::kelasKeparahanK3($kode) }}">{{ $kode }}</span>
                            <span class="k3-sub">{{ $p->indikator->nama_indikator ?? '—' }}</span>
                        </td>
                        <td class="kanan k3-poin">−{{ (int) ($p->indikator->bobot_poin ?? 0) }}</td>
                        <td><div class="k3-ket" title="{{ $p->keterangan }}">{{ $p->keterangan ?: '—' }}</div></td>
                        <td>{{ $p->pencatat?->namaTampil() ?? '—' }}</td>
                        <td>
                            <div class="k3-aksi">
                                @if ($kunci)
                                    <span class="k3-pill k3-pill-abu" title="Nilai KPI periode ini sudah divalidasi admin">Terkunci</span>
                                @elseif ($milik)
                                    <a href="{{ route('k3.pelanggaran.edit', $p) }}" class="k3-btn k3-btn-garis k3-btn-kecil">Ubah</a>
                                    <form method="POST" action="{{ route('k3.pelanggaran.destroy', $p) }}" onsubmit="return confirm('Hapus catatan pelanggaran ini? Nilai kedisiplinan karyawan akan ikut berubah.')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="k3-btn k3-btn-bahaya k3-btn-kecil">Hapus</button>
                                    </form>
                                @else
                                    <span class="k3-sub" style="margin:0">—</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="8" class="k3-kosong">Belum ada pelanggaran yang dicatat pada periode ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="k3-pagin">{{ $daftar->links() }}</div>
    </div>
</div>
@endsection
