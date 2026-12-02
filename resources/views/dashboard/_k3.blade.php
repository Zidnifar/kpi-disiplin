@extends('layouts.app')

@section('title', 'Dashboard Petugas K3')
@section('judul', 'Dashboard')

@section('isi')
@include('k3._gaya')
<div class="k3-page">
    <div style="margin-bottom:18px">
        <h2 style="font-size:22px;font-weight:700;margin:0 0 4px">Halo, {{ $pengguna->namaTampil() }}</h2>
        <p style="font-size:13px;color:#667085;margin:0">Ringkasan pelanggaran K3 dan surat peringatan · {{ $labelPeriode }}</p>
    </div>

    <section class="k3-stats">
        @foreach ($statistik as $s)
            <div class="k3-card k3-stat">
                <div>
                    <div class="k3-stat-num">{{ $s['nilai'] }}</div>
                    <div class="k3-stat-label">{{ $s['label'] }}</div>
                </div>
                <div class="k3-stat-ikon"><x-icon :nama="$s['ikon']" :ukuran="24" /></div>
            </div>
        @endforeach
    </section>

    <section class="k3-grid-2">
        <div class="k3-card">
            <div class="k3-card-head">
                <h2>Pelanggaran terbaru</h2>
                <a href="{{ route('k3.pelanggaran.index') }}" class="k3-btn k3-btn-garis k3-btn-kecil">Lihat semua</a>
            </div>
            <div class="k3-table-wrap">
                <table class="k3-table">
                    <thead>
                        <tr><th>Tanggal</th><th>Karyawan</th><th>Jenis</th><th class="kanan">Poin</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($terbaru as $p)
                        @php $kode = $p->indikator->kode_indikator ?? ''; @endphp
                        <tr>
                            <td style="white-space:nowrap">{{ \App\Support\Format::tanggal($p->tanggal_pelanggaran) }}</td>
                            <td>
                                <strong>{{ $p->karyawan->nama_karyawan ?? '—' }}</strong>
                                <span class="k3-sub">{{ $p->karyawan->departemen->nama_dept ?? '—' }}</span>
                            </td>
                            <td><span class="k3-pill {{ \App\Support\Format::kelasKeparahanK3($kode) }}">{{ $kode }}</span></td>
                            <td class="kanan k3-poin">−{{ (int) ($p->indikator->bobot_poin ?? 0) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="k3-kosong">Belum ada pelanggaran yang dicatat pada periode ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="k3-card">
            <div class="k3-card-head"><h2>Per jenis pelanggaran</h2></div>
            <div class="k3-card-body">
                @foreach ($perIndikator as $i)
                    <div class="k3-bar" title="{{ $i['nama'] }}">
                        <span>{{ $i['kode'] }}</span>
                        <div class="k3-bar-jalur">
                            <div class="k3-bar-isi {{ \App\Support\Format::kelasKeparahanK3($i['kode']) }}" style="width:{{ round($i['jumlah'] / $maksIndikator * 100) }}%"></div>
                        </div>
                        <span class="k3-bar-n">{{ $i['jumlah'] }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section class="k3-grid-2">
        <div class="k3-card">
            <div class="k3-card-head">
                <h2>Karyawan perlu perhatian</h2>
                <a href="{{ route('k3.rekap') }}" class="k3-btn k3-btn-garis k3-btn-kecil">Rekap karyawan</a>
            </div>
            <div class="k3-table-wrap">
                <table class="k3-table" style="min-width:420px">
                    <thead>
                        <tr><th>Karyawan</th><th class="tengah">Catatan</th><th class="kanan">Poin pengurang</th></tr>
                    </thead>
                    <tbody>
                    @forelse ($perhatian as $r)
                        <tr>
                            <td>
                                <strong>{{ $r['karyawan']->nama_karyawan }}</strong>
                                <span class="k3-sub">{{ $r['karyawan']->departemen->nama_dept ?? '—' }}</span>
                            </td>
                            <td class="tengah">{{ $r['jumlah'] }}</td>
                            <td class="kanan k3-poin">−{{ $r['poin'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="k3-kosong">Belum ada karyawan dengan catatan pada periode ini.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="k3-card">
            <div class="k3-card-head"><h2>Tugas saya</h2></div>
            <div class="k3-card-body">
                <ul class="k3-info-list">
                    <li>
                        <span>Data kehadiran menunggu konfirmasi</span>
                        <a href="{{ route('saya.konfirmasi') }}" class="k3-pill {{ $jumlahKonfirmasi > 0 ? 'k3-sev-2' : 'k3-pill-hijau' }}" style="text-decoration:none">{{ $jumlahKonfirmasi }}</a>
                    </li>
                </ul>
            </div>
        </div>
    </section>

    <section class="k3-pintas">
        <a href="{{ route('k3.pelanggaran.create') }}">
            <div class="k3-stat-ikon"><x-icon nama="alert" :ukuran="24" /></div>
            <div><strong>Catat Pelanggaran</strong><small>Input pelanggaran K3 atau surat peringatan</small></div>
        </a>
        <a href="{{ route('k3.pelanggaran.index') }}">
            <div class="k3-stat-ikon"><x-icon nama="clipboard" :ukuran="24" /></div>
            <div><strong>Riwayat Pelanggaran</strong><small>Lihat, ubah, atau hapus catatan saya</small></div>
        </a>
        <a href="{{ route('k3.rekap') }}">
            <div class="k3-stat-ikon"><x-icon nama="users" :ukuran="24" /></div>
            <div><strong>Rekap Karyawan</strong><small>Poin pengurang per karyawan</small></div>
        </a>
    </section>
</div>
@endsection
