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

    // RAB Tahunan berbasis item (B30).
    'tahunan' => [
        // Role yang boleh memilih divisi mana pun saat menyusun. Role lain terkunci ke divisi yang tertaut pada akunnya.
        'lintas_divisi' => ['Owner', 'Akuntan', 'Admin'],
        // Role yang boleh mengisi kode akun dan jenis pengeluaran (kolom abu-abu di Excel). RAB Tahunan tidak bisa disetujui sebelum semua item punya kode akun.
        'pengisi_akun' => ['Akuntan', 'Owner'],
    ],

    // B31: penutupan usulan RAB per tahun (BudgetDeadlineService). Yang dikunci hanya staf (role di luar `tahunan.lintas_divisi`).
    'penutupan' => [
        // Role yang boleh mengatur deadline dan membuka kembali satu divisi.
        'pengelola' => ['Owner', 'Admin'],
    ],

    // B31 tahap 2: tahap TAMBAHAN di depan `steps`, hanya untuk dokumen yang diajukan STAF divisi (role di luar `tahunan.lintas_divisi`).
    // Dokumen yang diajukan Owner/Akuntan/Admin tidak melewatinya, jadi alur lama tetap persis sama.
    // Daftar ini dibaca berurutan; set 'aktif' => true pada 'kepala_divisi' kelak untuk menambah persetujuan kepala divisi tanpa mengubah kode.
    'tahap_staf' => [
        ['kode' => 'kepala_divisi', 'label' => 'Kepala Divisi', 'role' => 'Kepala Divisi', 'aktif' => false],
        ['kode' => 'admin', 'label' => 'Review Admin', 'role' => 'Admin', 'aktif' => true],
    ],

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
