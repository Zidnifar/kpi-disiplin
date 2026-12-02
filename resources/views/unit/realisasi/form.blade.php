@extends('layouts.app')

@section('judul', 'Isi Realisasi Lembur')

@section('isi')
@php
    $jamRencanaMulai = \App\Support\Format::jam($rencana->jam_mulai);
    $jamRencanaSelesai = \App\Support\Format::jam($rencana->jam_selesai);
    $teksSesuai = 'Sesuai rencana';

    // Pesan galat yang sama (misalnya "Isi jam mulai untuk semua karyawan.") cukup tampil sekali
    $daftarGalat = collect($errors->all())->unique()->values();

    $jamValid = fn ($jam) => is_string($jam) && preg_match('/^\d{2}:\d{2}$/', $jam) === 1;
@endphp

<div class="rl-isi-page">

    <!-- Breadcrumb -->
    <nav class="rl-isi-crumb" aria-label="Breadcrumb">
        <a href="{{ route('unit.realisasi.index') }}">Realisasi Lembur</a>
        <span>/</span>
        <strong>Isi Realisasi · {{ $rencana->no_pengajuan }}</strong>
    </nav>

    <div class="rl-isi-panel">

        <div class="rl-isi-head">
            <h2>Formulir Realisasi Lembur</h2>
            <p>Isi jam lembur yang benar-benar dilaksanakan oleh setiap karyawan.</p>
        </div>

        <!-- Ringkasan rencana -->
        <div class="rl-isi-meta">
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

        @if ($daftarGalat->isNotEmpty())
            <div class="rl-isi-galat" role="alert">
                @foreach ($daftarGalat as $pesan)
                    <div>{{ $pesan }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('unit.realisasi.update', $rencana) }}" id="formRealisasi">
            @csrf
            @method('PUT')

            <!-- Jam realisasi per karyawan -->
            <div class="rl-isi-tabel-bungkus">
                <table class="rl-isi-tabel">
                    <thead>
                        <tr>
                            <th style="width: 17%;">Karyawan</th>
                            <th style="width: 14%;">Jam Mulai</th>
                            <th style="width: 14%;">Jam Selesai</th>
                            <th style="width: 10%;">Total</th>
                            <th>Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rencana->detail as $d)
                            @php
                                $id = $d->id_detail_lembur;
                                $mulai = old("baris.{$id}.jam_mulai_real", \App\Support\Format::jam($d->jam_mulai_real ?? $rencana->jam_mulai));
                                $selesai = old("baris.{$id}.jam_selesai_real", \App\Support\Format::jam($d->jam_selesai_real ?? $rencana->jam_selesai));

                                // Keterangan: pakai isian sebelumnya bila ada; bila belum, "Sesuai rencana"
                                // hanya jika jamnya sama dengan rencana.
                                $ketLama = old("baris.{$id}.catatan_realisasi", $d->catatan_realisasi);
                                $sesuaiRencana = $mulai === $jamRencanaMulai && $selesai === $jamRencanaSelesai;
                                $ket = ($ketLama !== null && $ketLama !== '') ? $ketLama : ($sesuaiRencana ? $teksSesuai : '');
                                $ketOtomatis = $ket === '' || $ket === $teksSesuai;

                                $total = $jamValid($mulai) && $jamValid($selesai)
                                    ? \App\Services\LemburService::hitungJam($mulai . ':00', $selesai . ':00')
                                    : null;
                            @endphp
                            <tr data-realisasi-baris
                                data-rencana-mulai="{{ $jamRencanaMulai }}"
                                data-rencana-selesai="{{ $jamRencanaSelesai }}">
                                <td><strong>{{ $d->karyawan->nama_karyawan ?? '—' }}</strong></td>
                                <td>
                                    <input type="time"
                                           class="rl-isi-input @error("baris.{$id}.jam_mulai_real") rl-isi-invalid @enderror"
                                           name="baris[{{ $id }}][jam_mulai_real]"
                                           value="{{ $mulai }}"
                                           aria-label="Jam mulai {{ $d->karyawan->nama_karyawan ?? '' }}"
                                           data-mulai required>
                                </td>
                                <td>
                                    <input type="time"
                                           class="rl-isi-input @error("baris.{$id}.jam_selesai_real") rl-isi-invalid @enderror"
                                           name="baris[{{ $id }}][jam_selesai_real]"
                                           value="{{ $selesai }}"
                                           aria-label="Jam selesai {{ $d->karyawan->nama_karyawan ?? '' }}"
                                           data-selesai required>
                                </td>
                                <td><span data-total>{{ \App\Support\Format::jumlahJam($total) }}</span></td>
                                <td>
                                    <input type="text"
                                           class="rl-isi-input rl-isi-ket"
                                           name="baris[{{ $id }}][catatan_realisasi]"
                                           value="{{ $ket }}"
                                           maxlength="255"
                                           placeholder="Jelaskan perbedaan dengan rencana"
                                           aria-label="Keterangan {{ $d->karyawan->nama_karyawan ?? '' }}"
                                           data-ket data-otomatis="{{ $ketOtomatis ? '1' : '0' }}">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Catatan umum -->
            <div class="rl-isi-catatan">
                <label for="catatan_realisasi_umum">Catatan Realisasi</label>
                <textarea id="catatan_realisasi_umum"
                          name="catatan_realisasi_umum"
                          maxlength="1000"
                          placeholder="Tambahkan catatan bila ada perbedaan dengan rencana...">{{ old('catatan_realisasi_umum', $rencana->catatan_realisasi) }}</textarea>
            </div>

            <div class="rl-isi-aksi">
                <a href="{{ route('unit.realisasi.index') }}" class="rl-isi-btn-putih">Batal</a>
                <button type="submit" class="rl-isi-btn-utama" id="tombolSimpan">
                    <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="#fff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 6 9 17l-5-5"/></svg>
                    <span>Simpan Realisasi</span>
                </button>
            </div>
        </form>
    </div>
</div>

<style>
.rl-isi-page {
    width: 100%;
    max-width: none;
    margin: 0;
    padding: 0 8px 28px;
    box-sizing: border-box;
    color: #111827;
    font-family: 'Segoe UI', Inter, Arial, sans-serif;
}

.rl-isi-page * {
    box-sizing: border-box;
}

.rl-isi-crumb {
    display: flex;
    align-items: center;
    gap: 14px;
    margin: 0 0 22px 2px;
    font-size: 14px;
    color: #667085;
}

.rl-isi-crumb a {
    color: #667085;
    text-decoration: none;
}

.rl-isi-crumb a:hover {
    color: #111827;
}

.rl-isi-crumb span {
    color: #98a2b3;
}

.rl-isi-crumb strong {
    color: #111827;
    font-weight: 600;
}

.rl-isi-panel {
    background: #fff;
    border: 1px solid #d0d5dd;
    border-radius: 26px;
    padding: 28px 28px 30px;
}

.rl-isi-head h2 {
    margin: 0 0 6px;
    font-size: 24px;
    font-weight: 600;
    color: #000;
}

.rl-isi-head p {
    margin: 0;
    font-size: 14px;
    color: #667085;
}

.rl-isi-meta {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 24px;
    margin: 28px 0 26px;
}

.rl-isi-meta span {
    display: block;
    margin-bottom: 6px;
    font-size: 14px;
    color: #667085;
}

.rl-isi-meta strong {
    display: block;
    font-size: 18px;
    font-weight: 600;
    color: #000;
}

.rl-isi-galat {
    margin-bottom: 18px;
    padding: 12px 16px;
    border: 1px solid #fda29b;
    border-radius: 12px;
    background: #fef3f2;
    color: #b42318;
    font-size: 13px;
    line-height: 1.6;
}

.rl-isi-tabel-bungkus {
    width: 100%;
    overflow-x: auto;
    border: 1px solid #acb1b9;
    border-radius: 14px;
}

.rl-isi-tabel {
    width: 100%;
    min-width: 820px;
    border-collapse: collapse;
}

.rl-isi-tabel thead {
    background: #eef2f6;
}

.rl-isi-tabel th {
    height: 52px;
    padding: 0 18px;
    text-align: left;
    font-size: 14px;
    font-weight: 600;
    color: #111827;
    white-space: nowrap;
}

.rl-isi-tabel td {
    padding: 14px 18px;
    border-top: 1px solid #e4e7ec;
    font-size: 15px;
    color: #111827;
    vertical-align: middle;
}

.rl-isi-tabel td strong {
    font-weight: 600;
}

.rl-isi-input {
    width: 124px;
    max-width: 100%;
    height: 40px;
    padding: 0 12px;
    border: 1px solid #d0dbea;
    border-radius: 11px;
    background: #fff;
    color: #111827;
    font-size: 15px;
    font-family: inherit;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.rl-isi-input.rl-isi-ket {
    width: 100%;
    max-width: 372px;
}

.rl-isi-input::placeholder {
    color: #98a2b3;
}

.rl-isi-input:focus {
    border-color: #ff941c;
    box-shadow: 0 0 0 3px rgba(255, 148, 28, .15);
}

.rl-isi-input.rl-isi-invalid {
    border-color: #f04438;
}

.rl-isi-catatan {
    margin-top: 26px;
}

.rl-isi-catatan label {
    display: block;
    margin-bottom: 8px;
    font-size: 14px;
    font-weight: 600;
    color: #667085;
}

.rl-isi-catatan textarea {
    width: 100%;
    min-height: 78px;
    padding: 14px 16px;
    border: 1px solid #d0dbea;
    border-radius: 11px;
    background: #fff;
    color: #111827;
    font-size: 15px;
    font-family: inherit;
    line-height: 1.5;
    resize: vertical;
    outline: none;
    transition: border-color .2s, box-shadow .2s;
}

.rl-isi-catatan textarea::placeholder {
    color: #98a2b3;
}

.rl-isi-catatan textarea:focus {
    border-color: #ff941c;
    box-shadow: 0 0 0 3px rgba(255, 148, 28, .15);
}

.rl-isi-aksi {
    display: flex;
    justify-content: flex-end;
    gap: 14px;
    margin-top: 26px;
}

.rl-isi-btn-putih,
.rl-isi-btn-utama {
    flex: 0 0 auto;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    height: 48px;
    padding: 0 30px;
    border-radius: 12px;
    font-size: 15px;
    font-weight: 600;
    font-family: inherit;
    text-decoration: none;
    cursor: pointer;
    transition: background .2s, border-color .2s;
}

.rl-isi-btn-putih {
    border: 1px solid #d0d5dd;
    background: #fff;
    color: #111827;
}

.rl-isi-btn-putih:hover {
    background: #f8fafc;
    border-color: #98a2b3;
}

.rl-isi-btn-utama {
    min-width: 218px;
    border: 0;
    background: #ff941c;
    color: #fff;
}

.rl-isi-btn-utama:hover {
    background: #e58316;
}

.rl-isi-btn-utama[disabled] {
    opacity: .6;
    cursor: not-allowed;
}

.rl-isi-btn-utama svg {
    width: 18px;
    height: 18px;
    stroke: #fff;
    stroke-width: 2.2;
    fill: none;
    stroke-linecap: round;
    stroke-linejoin: round;
}

@media (max-width: 900px) {
    .rl-isi-meta {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}

@media (max-width: 560px) {
    .rl-isi-panel {
        padding: 22px 18px 24px;
    }

    .rl-isi-aksi {
        flex-direction: column-reverse;
    }

    .rl-isi-btn-putih,
    .rl-isi-btn-utama {
        width: 100%;
    }
}
</style>
@endsection

@push('skrip')
<script>
(function () {
    const TEKS_SESUAI = @json($teksSesuai);

    // Rumus sama dengan LemburService::hitungJam: jam selesai <= jam mulai berarti melewati tengah malam.
    function detik(jam) {
        const bagian = jam.split(':').map(Number);
        return bagian[0] * 3600 + bagian[1] * 60;
    }

    function hitungJam(mulai, selesai) {
        if (!/^\d{2}:\d{2}$/.test(mulai) || !/^\d{2}:\d{2}$/.test(selesai)) return null;
        let selisih = detik(selesai) - detik(mulai);
        if (selisih <= 0) selisih += 86400;
        return Math.round(selisih / 3600 * 10) / 10;
    }

    function tulisJam(jam) {
        return jam === null ? '—' : String(jam).replace('.', ',') + ' jam';
    }

    document.querySelectorAll('[data-realisasi-baris]').forEach(function (baris) {
        const mulai = baris.querySelector('[data-mulai]');
        const selesai = baris.querySelector('[data-selesai]');
        const total = baris.querySelector('[data-total]');
        const ket = baris.querySelector('[data-ket]');

        // Selama keterangan belum diubah manual, isinya mengikuti: sama dengan rencana -> "Sesuai rencana".
        if (ket) {
            ket.addEventListener('input', function () { ket.dataset.otomatis = '0'; });
        }

        function perbarui() {
            total.textContent = tulisJam(hitungJam(mulai.value, selesai.value));

            if (ket && ket.dataset.otomatis === '1') {
                const sama = mulai.value === baris.dataset.rencanaMulai && selesai.value === baris.dataset.rencanaSelesai;
                ket.value = sama ? TEKS_SESUAI : '';
            }
        }

        mulai.addEventListener('input', perbarui);
        selesai.addEventListener('input', perbarui);
    });

    // Cegah klik ganda: pengiriman kedua akan ditolak karena status sudah Selesai.
    const form = document.getElementById('formRealisasi');
    const tombol = document.getElementById('tombolSimpan');
    if (form && tombol) {
        form.addEventListener('submit', function () {
            window.setTimeout(function () { tombol.disabled = true; }, 0);
        });
    }
})();
</script>
@endpush
