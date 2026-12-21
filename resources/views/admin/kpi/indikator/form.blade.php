@extends('layouts.app')

@php $ubah = $indikator !== null; @endphp
@section('title', $ubah ? 'Ubah Kriteria' : 'Tambah Kriteria')
@section('judul', $ubah ? 'Ubah Kriteria' : 'Tambah Kriteria')

@section('isi')
<div class="indikator-page" style="width: 100%; padding: 0 8px 24px; color: #101828;">

    <!-- Breadcrumb / Navigasi Halaman -->
    <div class="breadcrumb-area" style="margin-bottom: 20px; font-size: 13px; color: #667085;">
        <a href="{{ route('admin.kpi.indikator.index') }}" style="color: #667085; text-decoration: none;">Indikator KPI</a>
        <span style="margin: 0 6px;">/</span>
        <span style="color: #101828; font-weight: 500;">{{ $ubah ? 'Ubah Kriteria' : 'Tambah Kriteria' }}</span>
    </div>

    <!-- Card Formulir -->
    <div class="content-card" style="background: #fff; border: 1px solid #d0d5dd; border-radius: 20px; padding: 28px 32px;">

        <!-- Header Formulir -->
        <div class="form-header" style="margin-bottom: 28px;">
            <h2 style="font-size: 20px; font-weight: 700; color: #101828; margin-bottom: 4px;">Formulir Kriteria Disiplin</h2>
            <p style="font-size: 13px; color: #667085;">Bobot adalah jumlah poin yang dikurangkan dari 100 poin untuk setiap pelanggaran.</p>
        </div>

        @if ($sistem)
            <div style="margin-bottom: 24px; padding: 12px 16px; border: 1px solid #b2ddff; border-radius: 11px; background: #eff8ff; color: #175cd3; font-size: 13px; line-height: 1.5;">
                Kriteria ini dipakai langsung oleh aturan absensi, jadi kode dan statusnya tidak dapat diubah. Nama dan bobot tetap bisa disesuaikan.
            </div>
        @endif

        <form method="POST" action="{{ $ubah ? route('admin.kpi.indikator.update', $indikator) : route('admin.kpi.indikator.store') }}" novalidate autocomplete="off">
            @csrf
            @if ($ubah) @method('PUT') @endif

            <div style="display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 20px 32px; align-items: start;">

                <!-- BARIS 1 KIRI: Kode -->
                <div>
                    <label for="kode_indikator" style="display: block; font-size: 13px; font-weight: 600; color: #344054; margin-bottom: 8px;">Kode</label>
                    <input id="kode_indikator" name="kode_indikator" type="text" maxlength="10" value="{{ old('kode_indikator', $indikator?->kode_indikator) }}" placeholder="Contoh: TMK" @readonly($sistem) required style="width: 100%; height: 44px; padding: 0 14px; border: 1px solid {{ $sistem ? '#e4e7ec' : '#d0dbea' }}; border-radius: 11px; font-size: 14px; color: {{ $sistem ? '#667085' : '#101828' }}; outline: none; background: {{ $sistem ? '#f8f9fa' : '#fff' }}; box-sizing: border-box; text-transform: uppercase;">
                    @error('kode_indikator') <div style="font-size: 12px; color: #d92d20; display: block; margin-top: 4px;">{{ $message }}</div> @enderror
                </div>

                <!-- BARIS 1 KANAN: Bobot -->
                <div>
                    <label for="bobot_poin" style="display: block; font-size: 13px; font-weight: 600; color: #344054; margin-bottom: 8px;">Bobot (poin pengurang)</label>
                    <input id="bobot_poin" name="bobot_poin" type="number" min="1" max="100" value="{{ old('bobot_poin', $indikator?->bobot_poin) }}" placeholder="Contoh: 1" required style="width: 100%; height: 44px; padding: 0 14px; border: 1px solid #d0dbea; border-radius: 11px; font-size: 14px; color: #101828; outline: none; background: #fff; box-sizing: border-box;">
                    @error('bobot_poin') <div style="font-size: 12px; color: #d92d20; display: block; margin-top: 4px;">{{ $message }}</div> @enderror
                </div>

                <!-- BARIS 2: Kriteria (lebar penuh) -->
                <div style="grid-column: 1 / -1;">
                    <label for="nama_indikator" style="display: block; font-size: 13px; font-weight: 600; color: #344054; margin-bottom: 8px;">Kriteria</label>
                    <input id="nama_indikator" name="nama_indikator" type="text" maxlength="100" value="{{ old('nama_indikator', $indikator?->nama_indikator) }}" placeholder="Contoh: Terlambat Masuk Kerja Tanpa Keterangan" required style="width: 100%; height: 44px; padding: 0 14px; border: 1px solid #d0dbea; border-radius: 11px; font-size: 14px; color: #101828; outline: none; background: #fff; box-sizing: border-box;">
                    @error('nama_indikator') <div style="font-size: 12px; color: #d92d20; display: block; margin-top: 4px;">{{ $message }}</div> @enderror
                </div>

                <!-- BARIS 3 KIRI: Status -->
                <div>
                    <label for="status_indikator" style="display: block; font-size: 13px; font-weight: 600; color: #344054; margin-bottom: 8px;">Status</label>
                    <select id="status_indikator" name="status_indikator" class="custom-select" @disabled($sistem) required>
                        @foreach (['Aktif', 'Nonaktif'] as $s)
                            <option value="{{ $s }}" @selected(old('status_indikator', $indikator?->status_indikator ?? 'Aktif') === $s)>{{ $s }}</option>
                        @endforeach
                    </select>
                    <span style="display: block; font-size: 12px; color: #667085; margin-top: 4px;">Kriteria nonaktif tidak ikut dihitung pada perhitungan berikutnya.</span>
                    @error('status_indikator') <div style="font-size: 12px; color: #d92d20; display: block; margin-top: 4px;">{{ $message }}</div> @enderror
                </div>

                <!-- BARIS 3 KANAN: kosong -->
                <div></div>

                @if ($ubah)
                    <!-- Catatan perubahan bobot (lebar penuh) -->
                    <div style="grid-column: 1 / -1; font-size: 13px; color: #667085;">
                        Perubahan bobot berlaku pada perhitungan berikutnya. Hasil yang sudah tervalidasi tidak berubah.
                    </div>
                @endif

                <!-- BARIS 4: Tombol Aksi di Kolom Kanan Bawah -->
                <div></div>
                <div style="display: flex; align-items: center; justify-content: flex-end; gap: 12px;">
                    <button type="submit" style="height: 44px; padding: 0 28px; border: 0; border-radius: 11px; background: #ff941c; color: #fff; font-size: 14px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: background 0.2s;">
                        {{ $ubah ? 'Simpan Perubahan' : 'Simpan' }}
                    </button>
                    <a href="{{ route('admin.kpi.indikator.index') }}" style="height: 44px; padding: 0 24px; border: 1px solid #d0d5dd; border-radius: 11px; background: #fff; color: #344054; font-size: 14px; font-weight: 600; text-decoration: none; display: inline-flex; align-items: center; justify-content: center; cursor: pointer;">
                        Batal
                    </a>
                </div>

            </div>
        </form>
    </div>
</div>

<style>
.custom-select {
    width: 100%;
    height: 44px;
    padding: 0 42px 0 14px;
    border: 1px solid #d0dbea;
    border-radius: 11px;
    font-size: 14px;
    color: #344054;
    background: #fff;
    outline: none;
    cursor: pointer;
    box-sizing: border-box;
    -webkit-appearance: none;
    -moz-appearance: none;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%23101828' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m6 9 6 6 6-6'/%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 16px center;
}
.custom-select:disabled {
    background-color: #f8f9fa;
    color: #667085;
    border-color: #e4e7ec;
    cursor: not-allowed;
}
button[type="submit"]:hover {
    background: #e58316 !important;
}
@media (max-width: 760px) {
    .indikator-page form > div { grid-template-columns: 1fr !important; }
}
</style>
@endsection