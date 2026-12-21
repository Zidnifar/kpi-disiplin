@extends('layouts.app')

@section('title', 'Rekap Karyawan')
@section('judul', 'Rekap Karyawan')

@section('isi')
@include('k3._gaya')
<style>
    /* Kolom pencarian (dengan ikon) dan dropdown periode */
    .k3-cari { position: relative; flex: 0 1 380px; min-width: 240px; }
    .k3-cari svg {
        position: absolute; left: 14px; top: 50%; transform: translateY(-50%);
        width: 18px; height: 18px; color: #667085; pointer-events: none;
    }
    .k3-cari .k3-input { width: 100%; height: 44px; padding-left: 42px; }
    .k3-filter .k3-select { height: 44px; flex: 0 1 200px; }
    @media (max-width: 700px) {
        .k3-cari, .k3-filter .k3-select { flex: 1 1 100%; }
    }
</style>
<div class="k3-page">
    <div class="k3-card">
        <div class="k3-card-head">
            <h2>Rekap pelanggaran per karyawan</h2>
            <span class="k3-sub" style="margin:0">
                {{ $periode?->nama_periode ?? 'Triwulan berjalan' }} ·
                {{ \App\Support\Format::tanggal($rentang['awal']) }} – {{ \App\Support\Format::tanggal($rentang['akhir']) }}
            </span>
        </div>

        <form method="GET" action="{{ route('k3.rekap') }}" class="k3-filter">
            <div class="k3-cari">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="11" cy="11" r="7"></circle>
                    <path d="m20 20-4-4"></path>
                </svg>
                <input type="text" name="q" class="k3-input" value="{{ request('q') }}" placeholder="Cari nama karyawan..." aria-label="Cari nama karyawan">
            </div>
            <select name="periode" class="k3-select" onchange="this.form.submit()" aria-label="Periode">
                @forelse ($daftarPeriode as $p)
                    <option value="{{ $p->id_periode }}" @selected($periode?->id_periode === $p->id_periode)>{{ $p->nama_periode }}</option>
                @empty
                    <option value="">Triwulan berjalan</option>
                @endforelse
            </select>
        </form>

        <div class="k3-table-wrap">
            <table class="k3-table">
                <thead>
                    <tr>
                        <th class="tengah" style="width:56px">No</th>
                        <th>Karyawan</th>
                        <th>Unit</th>
                        <th class="tengah">Catatan K3</th>
                        <th class="kanan">Poin pengurang</th>
                        <th>Status</th>
                        <th class="kanan">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($karyawan as $i => $k)
                    @php
                        $r = $rekap->get($k->id_karyawan);
                        $jumlah = (int) ($r->jumlah ?? 0);
                        $poin = (int) ($r->poin ?? 0);
                    @endphp
                    <tr>
                        <td class="tengah" style="color:#667085">{{ $karyawan->firstItem() + $i }}</td>
                        <td>
                            <strong>{{ $k->nama_karyawan }}</strong>
                            <span class="k3-sub">{{ $k->jabatan }}</span>
                        </td>
                        <td>{{ $k->departemen->nama_dept ?? '—' }}</td>
                        <td class="tengah">{{ $jumlah }}</td>
                        <td class="kanan">
                            @if ($poin > 0) <span class="k3-poin">−{{ $poin }}</span> @else <span style="color:#667085">0</span> @endif
                        </td>
                        <td>
                            @if ($jumlah === 0)
                                <span class="k3-pill k3-pill-hijau">Bersih</span>
                            @else
                                <span class="k3-pill {{ $poin >= 20 ? 'k3-sev-4' : ($poin >= 10 ? 'k3-sev-3' : 'k3-sev-1') }}">{{ $jumlah }} catatan</span>
                            @endif
                        </td>
                        <td>
                            <div class="k3-aksi">
                                @if ($jumlah > 0)
                                    <a href="{{ route('k3.pelanggaran.index', array_filter(['periode' => $periode?->id_periode, 'q' => $k->nama_karyawan])) }}" class="k3-btn k3-btn-garis k3-btn-kecil">Lihat</a>
                                @endif
                                <a href="{{ route('k3.pelanggaran.create', ['karyawan' => $k->id_karyawan]) }}" class="k3-btn k3-btn-utama k3-btn-kecil">Catat</a>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="k3-kosong">Tidak ada karyawan yang cocok.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>

        <div class="k3-pagin">{{ $karyawan->links() }}</div>
    </div>
</div>
@endsection