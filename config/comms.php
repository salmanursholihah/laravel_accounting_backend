<?php

/**
 * SA-3: templat email sistem bawaan (cadangan bila baris di platform_email_templates tidak ada/nonaktif).
 * Pengganti ditulis {nama_variabel}. Email dikirim sebagai teks biasa.
 */
return [
    'templates' => [
        'email_massal' => [
            'nama' => 'Email massal ke Owner',
            'subjek' => '{subjek}',
            'isi' => "Halo {nama_pemilik},\n\n{isi}\n\nSalam,\nTim Kasira",
            'variabel' => ['subjek', 'isi', 'nama_pemilik'],
        ],
        'pengingat_trial' => [
            'nama' => 'Pengingat trial hampir habis',
            'subjek' => 'Trial paket {nama_paket} berakhir {sisa_hari} hari lagi',
            'isi' => "Halo {nama_pemilik},\n\nMasa trial paket {nama_paket} untuk {nama_perusahaan} berakhir pada {berakhir_pada} ({sisa_hari} hari lagi). Setelah itu perusahaan Anda kembali ke paket bawaan dan batas paket tersebut berlaku.\n\nHubungi kami untuk melanjutkan.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pemilik', 'nama_perusahaan', 'nama_paket', 'berakhir_pada', 'sisa_hari'],
        ],
        'pengingat_langganan' => [
            'nama' => 'Pengingat langganan hampir habis',
            'subjek' => 'Langganan {nama_paket} berakhir {sisa_hari} hari lagi',
            'isi' => "Halo {nama_pemilik},\n\nLangganan paket {nama_paket} untuk {nama_perusahaan} berakhir pada {berakhir_pada} ({sisa_hari} hari lagi). Setelah itu perusahaan Anda kembali ke paket bawaan dan batas paket tersebut berlaku.\n\nHubungi kami untuk memperpanjang.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pemilik', 'nama_perusahaan', 'nama_paket', 'berakhir_pada', 'sisa_hari'],
        ],
        'langganan_berakhir' => [
            'nama' => 'Pemberitahuan langganan berakhir',
            'subjek' => 'Langganan {nama_paket} telah berakhir',
            'isi' => "Halo {nama_pemilik},\n\nLangganan paket {nama_paket} untuk {nama_perusahaan} berakhir pada {berakhir_pada}. Perusahaan Anda sekarang memakai paket bawaan. Data Anda tidak dihapus.\n\nHubungi kami untuk mengaktifkan kembali.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pemilik', 'nama_perusahaan', 'nama_paket', 'berakhir_pada', 'sisa_hari'],
        ],
        'undangan_pengguna' => [
            'nama' => 'Undangan bergabung ke perusahaan',
            'subjek' => 'Undangan bergabung ke {nama_perusahaan}',
            'isi' => "Halo,\n\n{nama_pengundang} mengundang Anda bergabung ke {nama_perusahaan} sebagai {nama_role}.\n\nBuka tautan berikut dan masuk dengan email ini untuk menerima undangan:\n{tautan_undangan}\n\nUndangan berlaku sampai {berlaku_sampai}. Jika Anda belum punya akun, daftar dulu dengan email yang sama.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_perusahaan', 'nama_pengundang', 'nama_role', 'tautan_undangan', 'berlaku_sampai'],
        ],
        'reset_sandi' => [
            'nama' => 'Reset kata sandi',
            'subjek' => 'Reset kata sandi akun Anda',
            'isi' => "Halo {nama_pengguna},\n\nKami menerima permintaan untuk membuat kata sandi baru bagi akun Anda. Buka tautan berikut:\n{tautan_reset}\n\nTautan berlaku {masa_berlaku_menit} menit. Jika Anda tidak merasa memintanya, abaikan email ini; kata sandi Anda tidak berubah.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pengguna', 'tautan_reset', 'masa_berlaku_menit'],
        ],
        // Registrasi ke perusahaan yang sudah ada (Jalur B/C)
        'verifikasi_email' => [
            'nama' => 'Verifikasi email pendaftar',
            'subjek' => 'Verifikasi email Anda untuk bergabung ke {nama_perusahaan}',
            'isi' => "Halo {nama_pengguna},\n\nAnda mendaftar untuk bergabung ke {nama_perusahaan}. Buka tautan berikut untuk memverifikasi email Anda:\n{tautan_verifikasi}\n\nTautan berlaku sampai {berlaku_sampai}. Setelah verifikasi, pengelola perusahaan akan meninjau pendaftaran Anda.\n\nJika Anda tidak merasa mendaftar, abaikan email ini.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pengguna', 'nama_perusahaan', 'tautan_verifikasi', 'berlaku_sampai'],
        ],
        'pendaftar_baru' => [
            'nama' => 'Pendaftar baru menunggu persetujuan (ke Owner)',
            'subjek' => 'Pendaftar baru menunggu persetujuan di {nama_perusahaan}',
            'isi' => "Halo {nama_penerima},\n\n{nama_pendaftar} ({email_pendaftar}) sudah memverifikasi email dan meminta bergabung ke {nama_perusahaan} sebagai {nama_role}.\n\nTinjau pendaftaran di:\n{tautan_persetujuan}\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_penerima', 'nama_pendaftar', 'email_pendaftar', 'nama_perusahaan', 'nama_role', 'tautan_persetujuan'],
        ],
        'pendaftaran_disetujui' => [
            'nama' => 'Pendaftaran disetujui',
            'subjek' => 'Pendaftaran Anda di {nama_perusahaan} disetujui',
            'isi' => "Halo {nama_pengguna},\n\nPendaftaran Anda di {nama_perusahaan} sudah disetujui dengan role {nama_role}. Silakan masuk:\n{tautan_masuk}\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pengguna', 'nama_perusahaan', 'nama_role', 'tautan_masuk'],
        ],
        'pendaftaran_ditolak' => [
            'nama' => 'Pendaftaran ditolak',
            'subjek' => 'Pendaftaran Anda di {nama_perusahaan} tidak disetujui',
            'isi' => "Halo {nama_pengguna},\n\nMohon maaf, pendaftaran Anda untuk bergabung ke {nama_perusahaan} tidak disetujui oleh pengelola perusahaan.\n\n{alasan}\n\nJika menurut Anda ini keliru, hubungi pengelola perusahaan Anda.\n\nSalam,\nTim Kasira",
            'variabel' => ['nama_pengguna', 'nama_perusahaan', 'alasan'],
        ],
    ],
];
