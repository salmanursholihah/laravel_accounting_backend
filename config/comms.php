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
    ],
];
