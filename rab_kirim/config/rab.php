<?php

/**
 * Alur persetujuan Pengajuan Anggaran (RAB). Tahap dijalankan BERURUTAN; tahap terakhir adalah persetujuan final
 * dan, begitu disetujui, RAB langsung diterapkan ke tabel `budgets`.
 *
 * role = nama role (roles.nama) yang berhak memutuskan tahap itu. Pengaju tidak pernah boleh memutuskan pengajuannya sendiri.
 * Aturan lewati (DECISIONS #4 berlaku juga di sini): tahap otomatis "dilewati" bila
 *   - role pengaju sama dengan role tahap itu (mis. Akuntan yang mengajukan tidak perlu menyetujui dirinya sendiri), atau
 *   - `lewati_bila_role_kosong` = true, tahap itu BUKAN tahap final, dan perusahaan tidak punya anggota aktif dengan role tersebut.
 */
return [
    'steps' => [
        ['kode' => 'akuntan', 'label' => 'Akuntan', 'role' => 'Akuntan'],
        ['kode' => 'owner', 'label' => 'Owner (final)', 'role' => 'Owner'],
    ],

    'lewati_bila_role_kosong' => true,

    // Kirim email: ke penyetuju saat gilirannya tiba; ke pembuat/pengaju saat RAB disetujui final atau ditolak.
    // Pengirim memakai pengaturan SMTP platform; kegagalan kirim tidak menggagalkan persetujuan.
    'notifikasi_email' => true,

    // Lampiran (penawaran vendor, dasar perhitungan, dsb). Disimpan di disk PRIVAT dan hanya bisa diunduh lewat route berhak akses.
    'lampiran' => [
        'disk' => 'local',
        'maks_kb' => 5120,       // per berkas
        'maks_berkas' => 10,     // per RAB
        'ekstensi' => ['pdf', 'jpg', 'jpeg', 'png', 'xlsx', 'xls', 'docx', 'csv'],
    ],
];
