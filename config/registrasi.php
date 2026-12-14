<?php

return [
    // Feature flag utama. Default MATI: Jalur B & register-lewat-undangan tidak aktif sampai dinyalakan.
    'mandiri_aktif' => (bool) env('REGISTRASI_MANDIRI_AKTIF', false),
    'undangan_aktif' => (bool) env('REGISTRASI_UNDANGAN_AKTIF', false),

    // Nama role sistem (roles.company_id NULL) yang boleh dipilih pendaftar Jalur B.
    // Owner, Admin, Akuntan sengaja TIDAK ada di sini. Divalidasi di server via Rule::in.
    'role_mandiri' => ['Kasir', 'Gudang', 'Purchasing', 'Staf'],

    // Role yang hanya boleh diberikan oleh Owner (bukan Admin).
    'role_khusus_owner' => ['Admin'],

    // Role yang tidak boleh diberikan lewat jalur mana pun selain pembuatan company (Jalur A).
    'role_terlarang' => ['Owner'],

    'undangan_hari' => (int) env('REGISTRASI_UNDANGAN_HARI', 3),
    'verifikasi_menit' => 60 * 24 * 3,
    'kode_panjang' => 10,
    // Tanpa karakter ambigu (0/O, 1/I/L).
    'kode_alfabet' => 'ABCDEFGHJKMNPQRSTUVWXYZ23456789',

    'throttle' => [
        'bergabung_per_menit' => 5,
        'kode_per_jam' => 20,
        'verifikasi_ulang_per_jam' => 3,
    ],
];
