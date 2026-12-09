
@extends('layouts.app')
@section('title', 'Data Absensi Karyawan')
@section('judul', 'Data Absensi')

@section('isi')
<div class="absensi-page">

    {{-- FILTER PERIODE ABSENSI --}}
    <div class="filter-card-top">
        <h3>Periode Absensi</h3>

        <form action="{{ route('admin.absensi.index') }}" method="GET" class="filter-form-absensi">

            <div class="filter-item">
                <label for="bulan">Pilih Bulan</label>
                <input type="month" id="bulan" name="bulan"
                       value="{{ $bulan ?? now()->format('Y-m') }}" required>
            </div>

            <div class="filter-item">
                <label for="tanggal">Pilih Tanggal (Opsional)</label>
                <input type="date" id="tanggal" name="tanggal"
                       value="{{ request('tanggal') }}">
            </div>

            <div class="filter-item">
                <label for="shift">Shift</label>
                <select name="shift" id="shift" class="custom-select">
                    <option value="">Semua shift</option>
                    @foreach ($shiftPilihan ?? [] as $sh)
                        <option value="{{ $sh->id_shift }}"
                            @selected((string) request('shift') === (string) $sh->id_shift)>
                            {{ $sh->nama_shift }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-item">
                <label for="status">Status</label>
                <select name="status" id="status" class="custom-select">
                    <option value="">Semua status</option>
                    @foreach ($statusPilihan ?? [] as $s)
                        <option value="{{ $s }}" @selected(request('status') === $s)>
                            {{ $s }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-item">
                <label for="karyawan">Karyawan</label>
                <select name="karyawan" id="karyawan" class="custom-select">
                    <option value="">Semua karyawan</option>
                    @foreach ($karyawanPilihan ?? [] as $kw)
                        <option value="{{ $kw->id_karyawan }}"
                            @selected((string) request('karyawan') === (string) $kw->id_karyawan)>
                            {{ $kw->nama_karyawan }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="filter-item">
                <label for="konfirmasi">Konfirmasi</label>
                <select name="konfirmasi" id="konfirmasi" class="custom-select">
                    <option value="">Semua konfirmasi</option>
                    <option value="perlu" @selected(request('konfirmasi') === 'perlu')>
                        Perlu konfirmasi
                    </option>
                    <option value="tidak" @selected(request('konfirmasi') === 'tidak')>
                        Tidak perlu konfirmasi
                    </option>
                </select>
            </div>

            <div class="filter-submit">
                <button type="submit" class="btn-tampilkan">Tampilkan</button>
            </div>

        </form>
    </div>

    {{-- RINGKASAN STATISTIK --}}
    <div class="summary-grid">

        <div class="summary-card">
            <div class="summary-info">
                <h2>{{ $ringkasan['total'] ?? 0 }}</h2>
                <p>Daftar Hadir</p>
            </div>
            <div class="summary-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 11.2V12a8 8 0 1 1-4.7-7.3"/>
                    <path d="m8.5 11.5 3 3L21 5"/>
                </svg>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-info">
                <h2>{{ $ringkasan['terlambat'] ?? 0 }}</h2>
                <p>Terlambat</p>
            </div>
            <div class="summary-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 7v5l3 2"/>
                </svg>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-info">
                <h2>{{ $ringkasan['belum'] ?? 0 }}</h2>
                <p>Belum Dikonfirmasi</p>
            </div>
            <div class="summary-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="9"/>
                    <path d="M12 8v4M12 16h.01"/>
                </svg>
            </div>
        </div>

        <div class="summary-card">
            <div class="summary-info">
                <h2>{{ $ringkasan['bermasalah'] ?? 0 }}</h2>
                <p>Bermasalah</p>
            </div>
            <div class="summary-icon">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                     stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 3 2.8 19h18.4L12 3Z"/>
                    <path d="M12 9v4M12 16h.01"/>
                </svg>
            </div>
        </div>

    </div>

    {{-- DATA ABSENSI --}}
    <div class="content-card">

        <div class="content-heading">
            <div class="heading-info">
                <h2>Data Absensi Karyawan</h2>
                <p>
                    Periode:
                    @if (request('tanggal'))
                        {{ \App\Support\Format::tanggal(request('tanggal')) }}
                    @else
                        {{ \Carbon\Carbon::parse(($bulan ?? now()->format('Y-m')) . '-01')->translatedFormat('F Y') }}
                    @endif
                </p>
            </div>

            <div class="aksi-tabel">

                <a href="{{ route('admin.absensi.impor') }}" class="btn-impor">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor"
                         stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 3v12"/>
                        <path d="m7 10 5 5 5-5"/>
                        <path d="M5 17v4h14v-4"/>
                    </svg>
                    Impor Excel
                </a>

                @php
                    $pesanBersihkan = 'Hapus semua '
                        . ($ringkasan['total'] ?? 0)
                        . ' data absensi pada periode ini? Tindakan ini tidak dapat dibatalkan.';
                @endphp

                <form action="{{ route('admin.absensi.bersihkan') }}"
                      method="POST"
                      onsubmit='return confirm(@js($pesanBersihkan))'>
                    @csrf
                    @method('DELETE')

                    <input type="hidden" name="bulan" value="{{ $bulan }}">
                    <input type="hidden" name="tanggal" value="{{ request('tanggal') }}">
                    <input type="hidden" name="shift" value="{{ request('shift') }}">
                    <input type="hidden" name="status" value="{{ request('status') }}">
                    <input type="hidden" name="karyawan" value="{{ request('karyawan') }}">
                    <input type="hidden" name="konfirmasi" value="{{ request('konfirmasi') }}">

                    <button type="submit" class="btn-bersihkan">
                        Bersihkan Data
                    </button>
                </form>

            </div>
        </div>

        {{-- TABEL ABSENSI --}}
        <div class="table-wrapper">
            <table class="absensi-table">
                <thead>
                    <tr>
                        <th class="column-no">No</th>
                        <th>Karyawan</th>
                        <th>Tanggal</th>
                        <th>Shift</th>
                        <th>Masuk</th>
                        <th>Pulang</th>
                        <th>Status</th>
                        <th class="column-action">Aksi</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($daftar as $index => $a)
                        <tr>
                            <td class="column-no">
                                {{ $daftar->firstItem() + $index }}
                            </td>

                            <td class="nama-column">
                                {{ $a->karyawan->nama_karyawan ?? '—' }}
                            </td>

                            <td>
                                {{ \App\Support\Format::tanggal($a->tanggal_absen) }}
                            </td>

                            <td>
                                {{ $a->jadwal?->shift?->nama_shift ?? '—' }}
                            </td>

                            <td>
                                {{ \App\Support\Format::jam($a->jam_masuk) }}
                            </td>

                            <td>
                                {{ \App\Support\Format::jam($a->jam_pulang) }}
                            </td>

                            <td>
                                @php
                                    $statusClass = match($a->status_kehadiran) {
                                        'Hadir' => 'status-active',
                                        'Terlambat' => 'status-warning',
                                        'Perlu Dicek', 'Bermasalah' => 'status-pending',
                                        default => 'status-active'
                                    };
                                @endphp

                                <span class="status-badge {{ $statusClass }}">
                                    {{ $a->status_kehadiran }}
                                </span>

                                @if ($a->status_kehadiran === 'Perlu Dicek' && $a->keterangan_absen)
                                    <div class="keterangan-absen">
                                        {{ $a->keterangan_absen }}
                                    </div>
                                @endif
                            </td>

                            {{-- KOLOM AKSI --}}
                            <td>
                                @php
                                    $perlu = $a->status_kehadiran === 'Perlu Dicek'
                                        || $a->kesalahan->contains(
                                            fn ($k) => $k->status_perbaikan !== 'Selesai'
                                        );

                                    $sudah = ! $perlu
                                        && $a->kesalahan->contains(
                                            fn ($k) => $k->status_perbaikan === 'Selesai'
                                        );

                                    $pesanHapus = 'Hapus data absensi '
                                        . ($a->karyawan->nama_karyawan ?? '')
                                        . ' tanggal '
                                        . \App\Support\Format::tanggal($a->tanggal_absen)
                                        . '?';
                                @endphp

                                <div class="action-buttons">

                                    {{-- Kolom konfirmasi selalu disediakan --}}
                                    <div class="action-confirm">
                                        @if ($perlu)
                                            <a href="{{ route('admin.kesalahan.konfirmasi', $a) }}"
                                               class="btn-konfirmasi">
                                                Konfirmasi
                                            </a>
                                        @elseif ($sudah)
                                            <a href="{{ route('admin.kesalahan.konfirmasi', $a) }}"
                                               class="btn-konfirmasi btn-konfirmasi-selesai">
                                                Terkonfirmasi
                                            </a>
                                        @endif
                                    </div>

                                    {{-- Tombol hapus --}}
                                    <form action="{{ route('admin.absensi.hapus', $a) }}"
                                          method="POST"
                                          onsubmit='return confirm(@js($pesanHapus))'>
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit"
                                                class="btn-action"
                                                title="Hapus data absensi"
                                                aria-label="Hapus data absensi">
                                            <svg viewBox="0 0 24 24" fill="none"
                                                 stroke="currentColor" stroke-width="1.8"
                                                 stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M3 6h18"/>
                                                <path d="M8 6V4h8v2"/>
                                                <path d="m19 6-1 14H6L5 6"/>
                                                <path d="M10 11v5M14 11v5"/>
                                            </svg>
                                        </button>
                                    </form>

                                </div>
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="8" class="empty-data">
                                Belum ada data absensi pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        {{-- PAGINATION --}}
        <div class="pagination-area">
            <div class="paginasi">

                <span class="paginasi-info">
                    @if ($daftar->total() > 0)
                        Menampilkan {{ $daftar->firstItem() }}–{{ $daftar->lastItem() }}
                        dari {{ $daftar->total() }} data
                    @else
                        Tidak ada data
                    @endif
                </span>

                @if ($daftar->hasPages())
                    <nav class="paginasi-tombol" role="navigation" aria-label="Halaman">

                        @if ($daftar->onFirstPage())
                            <span class="nonaktif">‹</span>
                        @else
                            <a href="{{ $daftar->previousPageUrl() }}" rel="prev">‹</a>
                        @endif

                        @foreach ($daftar->linkCollection() as $link)
                            @if ($link['url'] === null)
                                @if ($link['label'] === '...')
                                    <span class="nonaktif">...</span>
                                @endif
                            @else
                                @if ($link['active'])
                                    <span class="aktif">{{ $link['label'] }}</span>
                                @else
                                    <a href="{{ $link['url'] }}">
                                        {!! $link['label'] == '&laquo; Previous'
                                            ? '‹'
                                            : ($link['label'] == 'Next &raquo;'
                                                ? '›'
                                                : $link['label']) !!}
                                    </a>
                                @endif
                            @endif
                        @endforeach

                        @if ($daftar->hasMorePages())
                            <a href="{{ $daftar->nextPageUrl() }}" rel="next">›</a>
                        @else
                            <span class="nonaktif">›</span>
                        @endif

                    </nav>
                @endif

            </div>
        </div>

    </div>
</div>

<style>
.absensi-page {
    width: 100%;
    padding: 0 8px 24px;
    color: #101828;
}

/* FILTER */
.filter-card-top {
    background: #fff;
    border: 1px solid #d0d5dd;
    border-radius: 20px;
    padding: 20px 24px;
    margin-bottom: 24px;
}

.filter-card-top h3 {
    font-size: 16px;
    font-weight: 600;
    margin: 0 0 18px;
    color: #101828;
}

.filter-form-absensi {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 16px;
    align-items: end;
}

.filter-item {
    min-width: 0;
}

.filter-item label {
    display: block;
    font-size: 12px;
    font-weight: 500;
    color: #667085;
    margin-bottom: 6px;
}

.filter-item input,
.filter-item select {
    width: 100%;
    height: 44px;
    box-sizing: border-box;
    border: 1px solid #d0dbea;
    border-radius: 11px;
    padding: 0 13px;
    background: #fff;
    color: #101828;
    font-size: 14px;
    outline: none;
}

.filter-item input:focus,
.filter-item select:focus {
    border-color: #ff941c;
    box-shadow: 0 0 0 3px rgba(255, 148, 28, .12);
}

.custom-select {
    cursor: pointer;
}

.filter-submit {
    display: flex;
}

.btn-tampilkan,
.btn-impor {
    height: 44px;
    padding: 0 21px;
    border: 0;
    border-radius: 11px;
    background: #ff941c;
    color: #fff;
    font-size: 14px;
    font-weight: 600;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 9px;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s;
}

.btn-tampilkan {
    width: 100%;
}

.btn-tampilkan:hover,
.btn-impor:hover {
    background: #e58316;
}

/* RINGKASAN */
.summary-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 20px;
    margin-bottom: 24px;
}

.summary-card {
    min-height: 96px;
    background: #fff;
    border: 1px solid #d0d5dd;
    border-radius: 20px;
    padding: 16px 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.summary-info h2 {
    font-size: 34px;
    line-height: 1.1;
    font-weight: 700;
    color: #000;
    margin: 0 0 5px;
}

.summary-info p {
    font-size: 13px;
    color: #344054;
    margin: 0;
}

.summary-icon {
    width: 48px;
    height: 48px;
    border-radius: 15px;
    background: #eef2f6;
    color: #101828;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
}

.summary-icon svg {
    width: 25px;
    height: 25px;
}

/* HEADING TABEL */
.content-card {
    background: #fff;
    border: 1px solid #d0d5dd;
    border-radius: 20px;
    overflow: hidden;
}

.content-heading {
    min-height: 80px;
    padding: 18px 23px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
}

.heading-info {
    min-width: 0;
}

.heading-info h2 {
    font-size: 20px;
    font-weight: 600;
    color: #101828;
    margin: 0 0 6px;
}

.heading-info p {
    font-size: 13px;
    color: #667085;
    margin: 0;
}

.aksi-tabel {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    gap: 10px;
    flex-shrink: 0;
}

.aksi-tabel form {
    margin: 0;
}

.btn-impor svg {
    width: 18px;
    height: 18px;
}

.btn-bersihkan {
    height: 44px;
    padding: 0 16px;
    border-radius: 11px;
    background: #fff;
    color: #b42318;
    border: 1px solid #fda29b;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: .2s;
}

.btn-bersihkan:hover {
    background: #fef3f2;
}

/* TABEL */
.table-wrapper {
    width: calc(100% - 46px);
    margin: 0 23px 20px;
    overflow-x: auto;
    border: 1px solid #d0d5dd;
    border-radius: 14px;
}

.absensi-table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}

.absensi-table th {
    height: 48px;
    background: #f8f9fa;
    color: #344054;
    font-size: 13px;
    font-weight: 600;
    text-align: left;
    padding: 0 20px;
    border-bottom: 1px solid #d0d5dd;
}

.absensi-table td {
    height: 60px;
    padding: 0 20px;
    border-bottom: 1px solid #eef2f6;
    font-size: 14px;
    color: #101828;
    vertical-align: middle;
}

.absensi-table tbody tr:last-child td {
    border-bottom: 0;
}

.absensi-table .column-no {
    width: 60px;
    text-align: center;
}

.absensi-table tbody td.column-no {
    text-align: center;
    color: #667085;
}

.absensi-table td.nama-column {
    font-weight: 500;
}

.absensi-table .column-action {
    width: 210px;
    min-width: 210px;
    text-align: center;
}

.status-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 75px;
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 500;
}

.status-active {
    background: #e6f4e9;
    color: #16834f;
}

.status-warning {
    background: #fef0c7;
    color: #b54708;
}

.status-pending {
    background: #fee4e2;
    color: #b42318;
}

.keterangan-absen {
    margin-top: 4px;
    font-size: 12px;
    color: #667085;
}

.empty-data {
    text-align: center !important;
    height: 90px !important;
    color: #667085 !important;
}

/* AKSI TABEL: POSISI TETAP */
.action-buttons {
    display: grid;
    grid-template-columns: 102px 36px;
    align-items: center;
    justify-content: center;
    gap: 10px;
}

.action-confirm {
    width: 102px;
    display: flex;
    align-items: center;
    justify-content: center;
}

.action-buttons form {
    margin: 0;
    width: 36px;
    height: 36px;
}

.btn-konfirmasi {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 102px;
    height: 40px;
    padding: 0 8px;
    box-sizing: border-box;
    border-radius: 10px;
    background: #ff941c;
    color: #fff;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    white-space: nowrap;
    transition: background .2s;
}

.btn-konfirmasi:hover {
    background: #e8850f;
}

.btn-konfirmasi-selesai {
    background: #fff;
    color: #344054;
    border: 1px solid #d0d5dd;
}

.btn-konfirmasi-selesai:hover {
    background: #f8fafc;
}

/* IKON HAPUS MENYERUPAI HALAMAN PENGGUNA */
.btn-action {
    width: 36px;
    height: 36px;
    border: 1px solid #d0dbea;
    border-radius: 10px;
    background: #fff;
    color: #344054;
    display: flex;
    align-items: center;
    justify-content: center;
    cursor: pointer;
    transition: .2s;
}

.btn-action svg {
    width: 17px;
    height: 17px;
}

.btn-action:hover {
    background: #f8fafc;
    border-color: #98a2b3;
}

/* PAGINATION */
.pagination-area {
    min-height: 55px;
    padding: 16px 23px;
}

.paginasi {
    display: flex;
    align-items: center;
    justify-content: space-between;
    width: 100%;
    font-size: 13px;
    color: #667085;
    gap: 12px;
}

.paginasi-tombol {
    display: flex;
    align-items: center;
    gap: 4px;
}

.paginasi-tombol a,
.paginasi-tombol span {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 32px;
    height: 32px;
    padding: 0 8px;
    border: 1px solid #d0d5dd;
    border-radius: 8px;
    background: #fff;
    color: #344054;
    font-size: 13px;
    text-decoration: none;
    transition: .2s;
}

.paginasi-tombol span.aktif {
    background: #ff941c;
    color: #fff;
    border-color: #ff941c;
    font-weight: 600;
}

.paginasi-tombol span.nonaktif {
    background: #f8f9fa;
    color: #98a2b3;
    cursor: not-allowed;
}

.paginasi-tombol a:hover {
    background: #f8fafc;
    border-color: #98a2b3;
}

/* RESPONSIF */
@media (max-width: 1100px) {
    .summary-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 900px) {
    .filter-form-absensi {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .content-heading {
        align-items: flex-start;
        flex-direction: column;
    }

    .aksi-tabel {
        width: 100%;
        justify-content: flex-start;
    }
}

@media (max-width: 560px) {
    .absensi-page {
        padding: 0 4px 20px;
    }

    .filter-card-top {
        padding: 16px;
    }

    .filter-form-absensi {
        grid-template-columns: 1fr;
    }

    .summary-grid {
        grid-template-columns: 1fr;
        gap: 12px;
    }

    .content-heading {
        padding: 16px;
    }

    .aksi-tabel {
        flex-wrap: wrap;
    }

    .table-wrapper {
        width: calc(100% - 24px);
        margin: 0 12px 16px;
    }

    .pagination-area {
        padding: 14px 16px;
        overflow-x: auto;
    }

    .paginasi {
        min-width: max-content;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const bulanInput = document.getElementById('bulan');
    const tanggalInput = document.getElementById('tanggal');

    if (!bulanInput || !tanggalInput) {
        return;
    }

    function sesuaikanTanggal() {
        const bulan = bulanInput.value;

        if (!bulan) {
            tanggalInput.removeAttribute('min');
            tanggalInput.removeAttribute('max');
            return;
        }

        const [tahun, nomorBulan] = bulan.split('-').map(Number);
        const tanggalTerakhir = new Date(tahun, nomorBulan, 0).getDate();

        const bulanAwal = `${bulan}-01`;
        const bulanAkhir = `${bulan}-${String(tanggalTerakhir).padStart(2, '0')}`;

        tanggalInput.min = bulanAwal;
        tanggalInput.max = bulanAkhir;

        if (tanggalInput.value && !tanggalInput.value.startsWith(bulan)) {
            tanggalInput.value = '';
        }
    }

    bulanInput.addEventListener('change', sesuaikanTanggal);
    sesuaikanTanggal();
});
</script>
@endsection
