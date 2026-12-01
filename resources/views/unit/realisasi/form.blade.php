@extends('layouts.app')

@section('judul', 'Isi Realisasi Lembur')

@section('isi')
    <div class="breadcrumb">
        <a href="{{ route('unit.realisasi.index') }}">Realisasi Lembur</a>
        <span>/</span>
        <strong>Isi Realisasi · {{ $rencana->no_pengajuan }}</strong>
    </div>

    <div class="kartu rl-panel">
        <div class="rl-form-head">
            <h2>Formulir Realisasi Lembur</h2>
            <p class="redup">Isi jam lembur yang benar-benar dilaksanakan oleh setiap karyawan.</p>
        </div>

        <div class="grid-info rl-meta-grid">
            <div>
                <span>No. Pengajuan</span>
                <strong>{{ $rencana->no_pengajuan }}</strong>
            </div>
            <div>
                <span>Tanggal Lembur</span>
                <strong>{{ \App\Support\Format::tanggal($rencana->tanggal_lembur) }}</strong>
            </div>
            <div>
                <span>Jam Rencana</span>
                <strong>{{ \App\Support\Format::rentangJam($rencana->jam_mulai, $rencana->jam_selesai) }}</strong>
            </div>
            <div>
                <span>Total Rencana</span>
                <strong>{{ \App\Support\Format::jumlahJam($rencana->totalJamRencana()) }}</strong>
            </div>
        </div>

        <form method="POST" action="{{ route('unit.realisasi.update', $rencana) }}" novalidate>
            @csrf
            @method('PUT')

            <div class="tabel-bungkus rl-tabel-border">
                <table class="tabel rl-tabel rl-form-tabel">
                    <thead>
                        <tr>
                            <th>Karyawan</th>
                            <th>Jam Mulai</th>
                            <th>Jam Selesai</th>
                            <th>Total</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rencana->detail as $d)
                            @php
                                $mulai = old("baris.{$d->id_detail_lembur}.jam_mulai_real", \App\Support\Format::jam($d->jam_mulai_real ?? $rencana->jam_mulai));
                                $selesai = old("baris.{$d->id_detail_lembur}.jam_selesai_real", \App\Support\Format::jam($d->jam_selesai_real ?? $rencana->jam_selesai));
                            @endphp
                            <tr data-realisasi-baris>
                                <td><strong>{{ $d->karyawan->nama_karyawan ?? '—' }}</strong></td>
                                <td>
                                    <input type="time" class="rl-input-time" name="baris[{{ $d->id_detail_lembur }}][jam_mulai_real]" value="{{ $mulai }}" data-mulai required>
                                </td>
                                <td>
                                    <input type="time" class="rl-input-time" name="baris[{{ $d->id_detail_lembur }}][jam_selesai_real]" value="{{ $selesai }}" data-selesai required>
                                </td>
                                <td>
                                    <span data-total>{{ \App\Support\Format::jumlahJam(\App\Services\LemburService::hitungJam($mulai . ':00', $selesai . ':00')) }}</span>
                                </td>
                                <td>
                                    <input type="text" class="rl-input-ket" name="baris[{{ $d->id_detail_lembur }}][catatan_realisasi]" value="{{ old("baris.{$d->id_detail_lembur}.catatan_realisasi", $d->catatan_realisasi) }}" maxlength="255" placeholder="Sesuai rencana">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @foreach ($errors->get('baris.*') as $pesan)
                <div class="galat">{{ $pesan[0] }}</div>
            @endforeach
            @error('baris')
                <div class="galat">{{ $message }}</div>
            @enderror

            <div class="bidang rl-catatan-field">
                <label for="catatan_realisasi_umum">Catatan Realisasi</label>
                <textarea id="catatan_realisasi_umum" name="catatan_realisasi_umum" placeholder="Tambahkan catatan bila ada perbedaan dengan rencana...">{{ old('catatan_realisasi_umum', $rencana->catatan_realisasi ?? '') }}</textarea>
            </div>

            <div class="aksi-form">
                <a href="{{ route('unit.realisasi.index') }}" class="tombol tombol-sekunder">Batal</a>
                <button type="submit" class="tombol tombol-utama">
                    <x-icon nama="check" :ukuran="18" />
                    Simpan Realisasi
                </button>
            </div>
        </form>
    </div>
@endsection