
@extends('layouts.app')

@php $ubah = $pelanggaran !== null; @endphp

@section('title', $ubah ? 'Ubah Pelanggaran' : 'Catat Pelanggaran')
@section('judul', $ubah ? 'Ubah Pelanggaran' : 'Catat Pelanggaran')

@section('isi')
@include('k3._gaya')

<style>
    /* Formulir memenuhi lebar halaman */
    .k3-page .k3-grid-form {
        display: block;
        width: 100%;
    }

    .k3-form-pelanggaran {
        width: 100%;
        padding: 26px 28px;
    }

    .k3-form-pelanggaran .k3-form-header {
        margin-bottom: 24px;
    }

    .k3-form-pelanggaran .k3-form-header h2 {
        font-size: 20px;
        font-weight: 700;
        margin: 0 0 4px;
        color: #101828;
    }

    .k3-form-pelanggaran .k3-form-header p {
        font-size: 13px;
        color: #667085;
        margin: 0;
    }

    .k3-form-pelanggaran .k3-field {
        width: 100%;
    }

    .k3-form-pelanggaran .k3-textarea {
        min-height: 120px;
        resize: vertical;
    }

    .k3-form-pelanggaran .k3-preview {
        margin-top: 10px;
    }

    .k3-form-pelanggaran .k3-form-actions {
        display: flex;
        justify-content: flex-end;
        gap: 12px;
        margin-top: 24px;
    }

    @media (max-width: 600px) {
        .k3-form-pelanggaran {
            padding: 20px 16px;
        }

        .k3-form-pelanggaran .k3-form-actions {
            flex-direction: column-reverse;
        }

        .k3-form-pelanggaran .k3-form-actions .k3-btn {
            width: 100%;
            justify-content: center;
        }
    }
</style>

<div class="k3-page">

    {{-- Breadcrumb --}}
    <div style="margin-bottom:20px;font-size:13px;color:#667085">
        <a href="{{ route('k3.pelanggaran.index') }}"
           style="color:#667085;text-decoration:none">
            Riwayat Pelanggaran
        </a>

        <span style="margin:0 6px">/</span>

        <span style="color:#101828;font-weight:500">
            {{ $ubah ? 'Ubah Pelanggaran' : 'Catat Pelanggaran' }}
        </span>
    </div>

    {{-- Formulir Pelanggaran --}}
    <div class="k3-grid-form">
        <div class="k3-card k3-form-pelanggaran">

            <div class="k3-form-header">
                <h2>
                    {{ $ubah ? 'Formulir Ubah Pelanggaran' : 'Formulir Pelanggaran K3' }}
                </h2>

                <p>
                    Catatan ini langsung mengurangi nilai kedisiplinan karyawan
                    pada periode penilaian yang memuat tanggalnya.
                </p>
            </div>

            <form method="POST"
                  action="{{ $ubah ? route('k3.pelanggaran.update', $pelanggaran) : route('k3.pelanggaran.store') }}"
                  autocomplete="off"
                  novalidate>

                @csrf

                @if ($ubah)
                    @method('PUT')
                @endif

                {{-- Karyawan --}}
                <div class="k3-field">
                    <label for="id_karyawan">Karyawan</label>

                    <select id="id_karyawan"
                            name="id_karyawan"
                            class="k3-select"
                            required>

                        <option value="">Pilih karyawan</option>

                        @foreach ($daftarKaryawan as $k)
                            <option
                                value="{{ $k->id_karyawan }}"
                                @selected(old('id_karyawan', $karyawanTerpilih) === $k->id_karyawan)>

                                {{ $k->nama_karyawan }} —
                                {{ $k->departemen->nama_dept ?? 'Tanpa unit' }}

                            </option>
                        @endforeach
                    </select>

                    @error('id_karyawan')
                        <span class="k3-error">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Jenis Pelanggaran --}}
                <div class="k3-field">
                    <label for="id_indikator">Jenis pelanggaran</label>

                    <select id="id_indikator"
                            name="id_indikator"
                            class="k3-select"
                            required>

                        <option value="">Pilih jenis pelanggaran</option>

                        @foreach ($daftarIndikator as $i)
                            <option
                                value="{{ $i->id_indikator }}"
                                data-poin="{{ (int) $i->bobot_poin }}"
                                @selected(old('id_indikator', $pelanggaran?->id_indikator) === $i->id_indikator)>

                                {{ $i->kode_indikator }} —
                                {{ $i->nama_indikator }}
                                (−{{ (int) $i->bobot_poin }} poin)

                            </option>
                        @endforeach
                    </select>

                    @error('id_indikator')
                        <span class="k3-error">{{ $message }}</span>
                    @enderror

                    <div class="k3-preview" id="k3-preview">
                        Nilai kedisiplinan karyawan berkurang
                        <strong id="k3-preview-poin">0</strong>
                        poin untuk satu kejadian.
                    </div>
                </div>

                {{-- Tanggal Pelanggaran --}}
                <div class="k3-field">
                    <label for="tanggal_pelanggaran">
                        Tanggal pelanggaran
                    </label>

                    <input
                        id="tanggal_pelanggaran"
                        name="tanggal_pelanggaran"
                        type="date"
                        class="k3-input"
                        max="{{ now()->toDateString() }}"
                        value="{{ old('tanggal_pelanggaran', $pelanggaran?->tanggal_pelanggaran?->format('Y-m-d') ?? now()->toDateString()) }}"
                        required
                    >

                    <span class="k3-bantuan">
                        Tanggal menentukan periode penilaian yang terkena pengurangan.
                    </span>

                    @error('tanggal_pelanggaran')
                        <span class="k3-error">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Keterangan --}}
                <div class="k3-field">
                    <label for="keterangan">Keterangan</label>

                    <textarea
                        id="keterangan"
                        name="keterangan"
                        class="k3-textarea"
                        maxlength="500"
                        placeholder="Uraikan kejadian, lokasi, atau nomor surat peringatan"
                        required>{{ old('keterangan', $pelanggaran?->keterangan) }}</textarea>

                    <span class="k3-bantuan">
                        Wajib diisi sebagai dasar catatan. Maksimal 500 karakter.
                    </span>

                    @error('keterangan')
                        <span class="k3-error">{{ $message }}</span>
                    @enderror
                </div>

                {{-- Tombol Aksi --}}
                <div class="k3-form-actions">
                    <a href="{{ route('k3.pelanggaran.index') }}"
                       class="k3-btn k3-btn-garis">
                        Batal
                    </a>

                    <button type="submit" class="k3-btn k3-btn-utama">
                        {{ $ubah ? 'Simpan perubahan' : 'Simpan pelanggaran' }}
                    </button>
                </div>

            </form>
        </div>
    </div>
</div>
@endsection

@push('skrip')
<script>
(function () {
    const pilih = document.getElementById('id_indikator');
    const kotak = document.getElementById('k3-preview');
    const angka = document.getElementById('k3-preview-poin');

    if (!pilih || !kotak || !angka) return;

    const tampil = () => {
        const poin = pilih.selectedOptions[0]
            ? pilih.selectedOptions[0].dataset.poin
            : null;

        kotak.style.display = poin ? 'block' : 'none';

        if (poin) {
            angka.textContent = poin;
        }
    };

    pilih.addEventListener('change', tampil);
    tampil();
})();
</script>
@endpush
