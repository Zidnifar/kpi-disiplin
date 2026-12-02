<?php

/*
|--------------------------------------------------------------------------
| Identitas sistem
|--------------------------------------------------------------------------
| Satu-satunya tempat nama sistem ditulis. Dipakai halaman login, sidebar, judul tab browser,
| dan halaman cetak laporan. Untuk mengganti nama, ubah nilai di sini (dan "inisial" bila perlu),
| lalu jalankan `php artisan config:clear` bila konfigurasi pernah di-cache.
|
| Jangan mengubah APP_NAME untuk keperluan ini: nama cookie sesi dan prefix cache diturunkan dari
| APP_NAME, sehingga mengubahnya membuat semua pengguna harus login ulang.
*/

return [
    // Singkatan dari "Sistem KPI Kedisiplinan"
    'nama' => 'SIPEKA',

    // Kepanjangan; tampil sebagai keterangan di bawah nama pada halaman login
    'nama_panjang' => 'Sistem KPI Kedisiplinan',

    // Dua huruf pada kotak logo sidebar bila gambar logo gagal dimuat
    'inisial' => 'SP',
];
