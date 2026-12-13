@php
    $rencana->loadMissing(['departemen', 'detail.karyawan.departemen']);

    $jumlahKaryawan = $rencana->detail->count();
    $totalRencana = $rencana->totalJamRencana();
    $totalRealisasi = $rencana->totalJamRealisasi();
@endphp

<div class="admin-lembur-detail">
    <div class="kartu">
        <div class="kartu-kepala">
            <div>
                <h2>{{ $rencana->no_pengajuan }}</h2>
                <p>Rincian pengajuan lembur dan karyawan yang terlibat</p>
            </div>

            <x-lencana :teks="$rencana->status_rencana" />
        </div>

        <div class="grid-info">
            <div>
                <span>Nomor Pengajuan</span>
                <strong>{{ $rencana->no_pengajuan }}</strong>
            </div>

            <div>
                <span>Unit Pengajuan</span>
                <strong>{{ $rencana->departemen->nama_dept ?? '—' }}</strong>
            </div>

            <div>
                <span>Tanggal Lembur</span>
                <strong>{{ \App\Support\Format::tanggal($rencana->tanggal_lembur) }}</strong>
            </div>

            <div>
                <span>Jumlah Karyawan</span>
                <strong>{{ $jumlahKaryawan }} orang</strong>
            </div>

            <div>
                <span>Total Jam Rencana</span>
                <strong>{{ \App\Support\Format::jumlahJam($totalRencana) }}</strong>
            </div>

            <div>
                <span>Total Jam Realisasi</span>
                <strong>
                    {{ $totalRealisasi !== null
                        ? \App\Support\Format::jumlahJam($totalRealisasi)
                        : 'Belum tersedia' }}
                </strong>
            </div>
        </div>
    </div>

    <div class="kartu">
        <div class="kartu-kepala">
            <h2>Daftar Karyawan Lembur</h2>
            <x-lencana :teks="$jumlahKaryawan . ' Karyawan'" />
        </div>

        <div class="table-wrapper">
            <table class="absensi-table">
                <thead>
                    <tr>
                        <th style="width: 55px;">No.</th>
                        <th>Nama Karyawan</th>
                        <th>Departemen</th>
                        <th style="text-align: right;">Jam Rencana</th>
                        <th style="text-align: right;">Jam Realisasi</th>
                        <th>Catatan Realisasi</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($rencana->detail as $detail)
                        <tr>
                            <td>{{ $loop->iteration }}</td>

                            <td>
                                <strong>
                                    {{ $detail->karyawan->nama_karyawan
                                        ?? 'Karyawan tidak ditemukan' }}
                                </strong>
                            </td>

                            <td>
                                {{ $detail->karyawan->departemen->nama_dept ?? '—' }}
                            </td>

                            <td style="text-align: right;">
                                {{ \App\Support\Format::jumlahJam(
                                    (float) $detail->jam_rencana
                                ) }}
                            </td>

                            <td style="text-align: right;">
                                {{ $detail->total_jam !== null
                                    ? \App\Support\Format::jumlahJam(
                                        (float) $detail->total_jam
                                    )
                                    : '—' }}
                            </td>

                            <td>
                                {{ $detail->catatan_realisasi ?: '—' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="empty-data">
                                Belum ada karyawan pada pengajuan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
