<div class="admin-lembur-detail" style="width:100%;padding:0 8px 24px;color:#101828;">

    <!-- INFORMASI PENGAJUAN -->
    <section style="background:#fff;border:1px solid #d0d5dd;border-radius:16px;padding:22px 24px;margin-bottom:18px;">

        <div style="display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:18px;">

            <div>
                <h2 style="font-size:20px;font-weight:700;margin:0 0 5px;">
                    {{ $rencana->no_pengajuan }}
                </h2>

                <p style="margin:0;color:#667085;font-size:13px;">
                    Rincian pengajuan lembur dan karyawan yang terlibat
                </p>
            </div>

            <span style="
                display:inline-flex;
                padding:6px 12px;
                border-radius:999px;
                font-size:12px;
                font-weight:600;
                background:{{ in_array($rencana->status_rencana, ['Disetujui', 'Selesai'], true) ? '#e6f4e9' : (in_array($rencana->status_rencana, ['Ditolak'], true) ? '#fdebed' : '#fef0c7') }};
                color:{{ in_array($rencana->status_rencana, ['Disetujui', 'Selesai'], true) ? '#16834f' : (in_array($rencana->status_rencana, ['Ditolak'], true) ? '#d92d20' : '#b54708') }};
            ">
                {{ $rencana->status_rencana }}
            </span>

        </div>

        <!-- RINGKASAN -->
        <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px;">

            <div>
                <div style="font-size:12px;color:#667085;margin-bottom:4px;">
                    Unit Pengajuan
                </div>
                <strong>{{ $rencana->departemen->nama_dept ?? '—' }}</strong>
            </div>

            <div>
                <div style="font-size:12px;color:#667085;margin-bottom:4px;">
                    Tanggal Lembur
                </div>
                <strong>{{ \App\Support\Format::tanggal($rencana->tanggal_lembur) }}</strong>
            </div>

            <div>
                <div style="font-size:12px;color:#667085;margin-bottom:4px;">
                    Jumlah Karyawan
                </div>
                <strong>{{ $rencana->detail->count() }} orang</strong>
            </div>

            <div>
                <div style="font-size:12px;color:#667085;margin-bottom:4px;">
                    Total Jam Rencana
                </div>
                <strong>
                    {{ \App\Support\Format::jumlahJam($rencana->totalJamRencana()) }}
                </strong>
            </div>

            <div>
                <div style="font-size:12px;color:#667085;margin-bottom:4px;">
                    Total Jam Realisasi
                </div>
                <strong>
                    {{ $rencana->totalJamRealisasi() !== null
                        ? \App\Support\Format::jumlahJam($rencana->totalJamRealisasi())
                        : 'Belum tersedia' }}
                </strong>
            </div>

        </div>
    </section>

    <!-- DAFTAR KARYAWAN -->
    <section style="background:#fff;border:1px solid #d0d5dd;border-radius:16px;padding:22px 24px;">

        <h3 style="font-size:16px;font-weight:700;margin:0 0 16px;">
            Daftar Karyawan Lembur
        </h3>

        <div style="overflow-x:auto;">
            <table style="width:100%;border-collapse:collapse;min-width:680px;">

                <thead>
                    <tr style="background:#f9fafb;text-align:left;">
                        <th style="padding:12px;border-bottom:1px solid #e4e7ec;">No.</th>
                        <th style="padding:12px;border-bottom:1px solid #e4e7ec;">Nama Karyawan</th>
                        <th style="padding:12px;border-bottom:1px solid #e4e7ec;">Departemen</th>
                        <th style="padding:12px;border-bottom:1px solid #e4e7ec;text-align:right;">Jam Rencana</th>
                        <th style="padding:12px;border-bottom:1px solid #e4e7ec;text-align:right;">Jam Realisasi</th>
                        <th style="padding:12px;border-bottom:1px solid #e4e7ec;">Catatan Realisasi</th>
                    </tr>
                </thead>

                <tbody>
                    @forelse ($rencana->detail as $detail)
                        <tr>
                            <td style="padding:12px;border-bottom:1px solid #eaecf0;">
                                {{ $loop->iteration }}
                            </td>

                            <td style="padding:12px;border-bottom:1px solid #eaecf0;font-weight:600;">
                                {{ $detail->karyawan->nama_karyawan ?? 'Karyawan tidak ditemukan' }}
                            </td>

                            <td style="padding:12px;border-bottom:1px solid #eaecf0;">
                                {{ $detail->karyawan->departemen->nama_dept ?? '—' }}
                            </td>

                            <td style="padding:12px;border-bottom:1px solid #eaecf0;text-align:right;">
                                {{ \App\Support\Format::jumlahJam((float) $detail->jam_rencana) }}
                            </td>

                            <td style="padding:12px;border-bottom:1px solid #eaecf0;text-align:right;">
                                {{ $detail->total_jam !== null
                                    ? \App\Support\Format::jumlahJam((float) $detail->total_jam)
                                    : '—' }}
                            </td>

                            <td style="padding:12px;border-bottom:1px solid #eaecf0;">
                                {{ $detail->catatan_realisasi ?: '—' }}
                            </td>
                        </tr>

                    @empty
                        <tr>
                            <td colspan="6" style="padding:20px;text-align:center;color:#667085;">
                                Belum ada karyawan pada pengajuan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>

            </table>
        </div>
    </section>
</div>
