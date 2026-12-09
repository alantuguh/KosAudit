<?php

/*
|--------------------------------------------------------------------------
| Pengaturan tampilan & operasional KosAudit
|--------------------------------------------------------------------------
| Nilai bisa diubah lewat .env tanpa menyentuh kode.
*/

return [
    // Nama properti yang tampil di header, sidebar, dan dokumen BAST.
    'property_name' => env('KOSAUDIT_PROPERTY_NAME', 'Kost Putri Griya Asri'),

    // Alamat properti (opsional) untuk dokumen BAST.
    'property_address' => env('KOSAUDIT_PROPERTY_ADDRESS', 'Surakarta, Jawa Tengah'),

    // Batas waktu layanan deposit: setiap langkah Owner (terbitkan rincian,
    // tanggapi keberatan, catat transfer) diharapkan selesai dalam N jam.
    'deposit_sla_hours' => (int) env('KOSAUDIT_DEPOSIT_SLA_HOURS', 24),
    
    // Tampilkan halaman UI kit (hanya baca) di luar environment local.
    'show_ui_kit' => (bool) env('KOSAUDIT_SHOW_UI_KIT', false),
];
