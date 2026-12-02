@extends('layouts.app')

@section('title', 'Rincian Poin Pengurang')
@section('judul', 'Rincian Poin Pengurang')

@section('isi')
<div class="kartu">
    <div class="kartu-kepala">
        <h2>Rincian Poin Pengurang</h2>
        <div class="aksi-tabel">
            <a href="{{ route('saya.kpi.riwayat') }}" class="tombol tombol-sekunder"><x-icon nama="file" :ukuran="18" /> Riwayat KPI</a>
            <a href="{{ route('saya.kpi') }}" class="tombol tombol-sekunder"><x-icon nama="chart" :ukuran="18" /> Nilai KPI</a>
        </div>
    </div>

    @if ($semua->isNotEmpty())
        <form method="GET" class="filter-bar">
            <select name="periode" onchange="this.form.submit()" aria-label="Periode">
                @foreach ($semua as $h)
                    <option value="{{ $h->id_periode }}" @selected($hasil && $hasil->id_hasil === $h->id_hasil)>
                        {{ $h->periode->nama_periode ?? ('Triwulan ' . $h->periode->triwulan . ' ' . $h->periode->tahun) }}
                    </option>
                @endforeach
            </select>
        </form>
    @endif
    <p class="redup">Hanya hasil yang sudah divalidasi admin yang ditampilkan.</p>
</div>

@if (! $hasil)
    <div class="kartu"><p class="redup">Belum ada hasil KPI yang divalidasi.</p></div>
@else
    <div class="kartu">
        <h2>{{ $hasil->periode->nama_periode ?? ('Triwulan ' . $hasil->periode->triwulan . ' ' . $hasil->periode->tahun) }}</h2>
        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="kanan">Nilai awal</th>
                        <th class="kanan">Total pengurang</th>
                        <th class="kanan">Nilai triwulan</th>
                        <th>Predikat</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="kanan">{{ \App\Support\Format::nilai((float) ($hasil->nilai_awal ?? 100)) }}</td>
                        <td class="kanan">− {{ \App\Support\Format::nilai((float) $hasil->total_pengurang) }}</td>
                        <td class="kanan"><strong>{{ \App\Support\Format::nilai($hasil->nilai_triwulan) }}</strong></td>
                        <td>{{ $hasil->predikat->nama_predikat ?? '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="kartu">
        <h2>Kriteria yang mengurangi nilai</h2>
        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="tengah" style="width:56px">No</th>
                        <th>Kode</th>
                        <th>Kriteria</th>
                        <th class="kanan">Frekuensi</th>
                        <th class="kanan">Bobot (poin)</th>
                        <th class="kanan">Total pengurang</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($hasil->detail as $d)
                    <tr>
                        <td class="tengah">{{ $loop->iteration }}</td>
                        <td><strong>{{ $d->indikator->kode_indikator ?? '—' }}</strong></td>
                        <td>{{ $d->indikator->nama_indikator ?? '—' }}</td>
                        <td class="kanan">{{ (int) $d->frekuensi }}</td>
                        <td class="kanan">{{ (int) $d->bobot_poin }}</td>
                        <td class="kanan"><strong>− {{ (int) $d->total_pengurang }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="tengah redup">Tidak ada poin pengurang pada periode ini.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
