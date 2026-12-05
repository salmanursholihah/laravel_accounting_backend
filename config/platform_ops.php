<?php

/** SA-4: operasional platform. Nilai bawaan; retensi bisa diubah Super Admin (tabel platform_retention_policies). */
return [
    // Driver backup: 'fake' hanya mencatat (pengembangan/tes). Backup sungguhan (XtraBackup + binlog) berjalan di luar aplikasi
    // dan dicatat lewat "Catat backup eksternal"; driver sungguhan didaftarkan di sini dan mengimplementasikan BackupDriver.
    'backup_driver' => env('PLATFORM_BACKUP_DRIVER', 'fake'),
    'backup_drivers' => [
        'fake' => \App\Services\Platform\Backup\FakeBackupDriver::class,
        'mysqldump' => \App\Services\Platform\Backup\MysqldumpBackupDriver::class, // SA-6: backup sungguhan, set PLATFORM_BACKUP_DRIVER=mysqldump
    ],
    'mysqldump_path' => env('PLATFORM_MYSQLDUMP_PATH', 'mysqldump'),
    'backup_dir' => env('PLATFORM_BACKUP_DIR', storage_path('app/backups/platform')),
    'backup_keep' => (int) env('PLATFORM_BACKUP_KEEP', 14),
    'backup_timeout' => (int) env('PLATFORM_BACKUP_TIMEOUT', 3600),
    'backup_stale_hours' => 26,
    'recalc_stuck_minutes' => 15,
    'data_request_days' => 14,
    'maintenance_exempt' => ['platform', 'platform/*', 'api/v1/webhooks/*', 'up'],

    // SA-12: ekspor satu perusahaan ke berkas di server (privat, dihapus otomatis setelah keep_days)
    'company_export' => ['dir' => env('PLATFORM_EXPORT_DIR', storage_path('app/platform-exports')), 'keep_days' => (int) env('PLATFORM_EXPORT_KEEP_DAYS', 14)],

    // SA-7: katup darurat daftar IP (isi true di .env bila semua Super Admin terkunci) dan batas sesi bawaan
    'ip_allowlist_bypass' => (bool) env('PLATFORM_IP_ALLOWLIST_BYPASS', false),
    'session' => ['idle_menit' => 30, 'maks_jam' => 8],
    'app_version' => env('APP_VERSION'),
    // SA-6d: pengingat langganan (hari sebelum berakhir) ke Owner
    'reminders' => ['email' => (bool) env('PLATFORM_REMINDER_EMAIL', true), 'hari' => [7, 3, 1]],

    // SA-6c: peringatan otomatis ke Super Admin (email lewat `platform:alerts`, banner di dashboard selalu tampil)
    'alerts' => [
        'email' => (bool) env('PLATFORM_ALERT_EMAIL', true),
        'ulang_jam' => 24,
        'job_gagal_min' => 10,
        'pemeliharaan_jam' => 6,
    ],

    // SA-9: salinan backup ke luar server. Isi PLATFORM_OFFSITE_DISK dengan NAMA disk di config/filesystems.php (mis. s3, juga untuk Wasabi/R2/MinIO
    // lewat AWS_ENDPOINT). Kosong = mati. Kredensial tetap di .env/filesystems, tidak pernah disimpan di database.
    'offsite' => [
        'disk' => env('PLATFORM_OFFSITE_DISK'),
        'prefix' => env('PLATFORM_OFFSITE_PREFIX', 'platform-backups'),
        'keep' => (int) env('PLATFORM_OFFSITE_KEEP', 30),
        'stale_hours' => (int) env('PLATFORM_OFFSITE_STALE_HOURS', 50),
    ],
    // SA-9: uji restore sungguhan = impor dump ke database sementara (platform_rt_xxxx) lalu dihapus. Mati secara bawaan.
    // Pakai user MySQL khusus (hak penuh hanya pada `platform_rt\_%`) lewat PLATFORM_RESTORE_DB_*; kosong = pakai koneksi utama.
    'restore_test' => [
        'real' => (bool) env('PLATFORM_RESTORE_REAL', false),
        'mysql_path' => env('PLATFORM_MYSQL_PATH', 'mysql'),
        'host' => env('PLATFORM_RESTORE_DB_HOST'),
        'port' => env('PLATFORM_RESTORE_DB_PORT'),
        'username' => env('PLATFORM_RESTORE_DB_USERNAME'),
        'password' => env('PLATFORM_RESTORE_DB_PASSWORD'),
        'timeout' => (int) env('PLATFORM_RESTORE_TIMEOUT', 3600),
        'stale_days' => 45,
    ],

    'retention' => [
        'login_histories' => ['label' => 'Riwayat login', 'hari' => 365],
        'webhook_selesai' => ['label' => 'Webhook selesai diproses', 'hari' => 180],
        'undangan_kedaluwarsa' => ['label' => 'Undangan kedaluwarsa/dicabut', 'hari' => 30],
        'job_gagal' => ['label' => 'Job gagal', 'hari' => 30],
        'integritas_run' => ['label' => 'Riwayat pemeriksaan integritas', 'hari' => 90],
        'backup_run' => ['label' => 'Riwayat backup', 'hari' => 400],
    ],
];
