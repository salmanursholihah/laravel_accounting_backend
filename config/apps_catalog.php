<?php

/**
 * SA-3: katalog Toko Aplikasi bawaan. Dipakai (1) sebagai data awal tabel marketplace_apps dan (2) sebagai cadangan bila tabel kosong.
 * Kolom `cek` menentukan cara status per perusahaan dihitung: midtrans | ecommerce | npwp | ai | none.
 * Kolom `kode` sama dengan kode feature flag / fitur rbac.
 */
return [
    ['kode' => 'smartlink_e_payment', 'grup' => 'Pembayaran', 'nama' => 'SmartLink e-Payment', 'deskripsi' => 'Kirim tautan pembayaran ke pelanggan lewat Midtrans; pelunasan faktur tercatat otomatis.', 'route' => 'web.cashbank.epayment.index', 'cek' => 'midtrans'],
    ['kode' => 'smartlink_virtual_account', 'grup' => 'Pembayaran', 'nama' => 'SmartLink Virtual Account & QRIS', 'deskripsi' => 'Buat nomor Virtual Account bank atau QRIS untuk faktur penjualan.', 'route' => 'web.cashbank.va.index', 'cek' => 'midtrans'],
    ['kode' => 'smartlink_e_commerce', 'grup' => 'Penjualan', 'nama' => 'SmartLink e-Commerce', 'deskripsi' => 'Hubungkan toko online sendiri; pesanan masuk menjadi Pesanan Penjualan.', 'route' => 'web.sales.ecommerce.index', 'cek' => 'ecommerce'],
    ['kode' => 'check_in', 'grup' => 'Penjualan', 'nama' => 'Check In', 'deskripsi' => 'Catat kunjungan petugas lapangan lengkap dengan lokasi.', 'route' => 'web.sales.check-ins.index', 'cek' => 'none'],
    ['kode' => 'email_faktur_pajak', 'grup' => 'Pajak', 'nama' => 'Email Faktur Pajak', 'deskripsi' => 'Kirim faktur pajak penjualan ke email pelanggan.', 'route' => 'web.tax.invoice-emails.index', 'cek' => 'none'],
    ['kode' => 'e_faktur_ctas', 'grup' => 'Pajak', 'nama' => 'e-Faktur Coretax', 'deskripsi' => 'Siapkan berkas XML faktur pajak keluaran untuk diunggah ke Coretax.', 'route' => 'web.tax.ctas.index', 'cek' => 'npwp'],
    ['kode' => 'analisa_ai', 'grup' => 'Laporan', 'nama' => 'Analisa AI', 'deskripsi' => 'Tanya data usaha dengan bahasa biasa; jawaban dari ringkasan angka usaha.', 'route' => 'web.reports.ai.index', 'cek' => 'ai'],
];
