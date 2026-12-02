@extends('layouts.app')

@section('title', 'Rekap KPI Unit')
@section('judul', 'Rekap KPI Unit')

@section('isi')
@php
    $label = $pilihan['label'] ?? null;
    $twAwal = $pilihan ? (($pilihan['semester'] - 1) * 2 + 1) : null; // semester 1: TW1-2, semester 2: TW3-4
@endphp

<div class="kartu">
    <div class="kartu-kepala">
        <h2>Rekap KPI Unit</h2>
        <div class="aksi-tabel">
            <a href="{{ route('unit.kpi.nilai') }}" class="tombol tombol-sekunder"><x-icon nama="chart" :ukuran="18" /> Nilai karyawan</a>
        </div>
    </div>
    <form method="GET" class="filter-bar">
        <select name="semester" onchange="this.form.submit()" aria-label="Semester">
            @forelse ($semesterPilihan as $s)
                <option value="{{ $s['nilai'] }}" @selected(($pilihan['nilai'] ?? null) === $s['nilai'])>{{ $s['label'] }}</option>
            @empty
                <option value="">Belum ada periode</option>
            @endforelse
        </select>
    </form>
    <p class="redup">Hanya nilai yang sudah divalidasi admin yang dihitung.</p>
</div>

@if (! $pilihan)
    <div class="kartu"><p class="redup">Belum ada periode penilaian.</p></div>
@else
    <div class="kartu">
        <h2>Ringkasan {{ $label }}</h2>
        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="kanan">Karyawan</th>
                        <th class="kanan">Rata-rata</th>
                        <th class="kanan">Tertinggi</th>
                        <th class="kanan">Terendah</th>
                        <th class="kanan">TW {{ $twAwal }} (rata-rata)</th>
                        <th class="kanan">TW {{ $twAwal + 1 }} (rata-rata)</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="kanan">{{ $data['jumlah'] }}</td>
                        <td class="kanan">{{ $data['rata'] !== null ? \App\Support\Format::nilai($data['rata']) : '—' }}</td>
                        <td class="kanan">{{ $data['tertinggi'] !== null ? \App\Support\Format::nilai($data['tertinggi']) : '—' }}</td>
                        <td class="kanan">{{ $data['terendah'] !== null ? \App\Support\Format::nilai($data['terendah']) : '—' }}</td>
                        <td class="kanan">{{ $rataTw['tw1'] !== null ? \App\Support\Format::nilai($rataTw['tw1']) : '—' }}</td>
                        <td class="kanan">{{ $rataTw['tw2'] !== null ? \App\Support\Format::nilai($rataTw['tw2']) : '—' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <div class="kartu">
        <h2>Sebaran predikat</h2>
        <div class="grafik">
            @php $maks = max(1, ...array_values($sebaran ?: [1])); @endphp
            @forelse ($sebaran as $nama => $jumlah)
                <div class="bar-baris">
                    <span>{{ $nama }}</span>
                    <div class="bar-jalur"><div class="bar-isi" style="width: {{ round($jumlah / $maks * 100) }}%"></div></div>
                    <span class="bar-nilai">{{ $jumlah }}</span>
                </div>
            @empty
                <p class="redup">Belum ada nilai semester tervalidasi untuk unit ini.</p>
            @endforelse
        </div>
    </div>

    <div class="kartu">
        <h2>5 peringkat teratas</h2>
        <div class="tabel-bungkus">
            <table class="tabel">
                <thead>
                    <tr>
                        <th class="tengah" style="width:56px">No</th>
                        <th>Nama</th>
                        <th class="kanan">TW {{ $twAwal }}</th>
                        <th class="kanan">TW {{ $twAwal + 1 }}</th>
                        <th class="kanan">Semester</th>
                        <th>Predikat</th>
                    </tr>
                </thead>
                <tbody>
                @forelse ($peringkat as $i => $r)
                    <tr>
                        <td class="tengah">{{ $loop->iteration }}</td>
                        <td>{{ $r['karyawan']->nama_karyawan }}</td>
                        <td class="kanan">{{ $r['tw1'] !== null ? \App\Support\Format::nilai($r['tw1']) : '—' }}</td>
                        <td class="kanan">{{ $r['tw2'] !== null ? \App\Support\Format::nilai($r['tw2']) : '—' }}</td>
                        <td class="kanan"><strong>{{ \App\Support\Format::nilai($r['semester']) }}</strong></td>
                        <td>{{ $r['predikat'] ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="tengah redup">Belum ada nilai semester yang bisa diperingkat.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
