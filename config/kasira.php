<?php

/*
| Pengaturan tampilan Kasira.
| segera_aktif: daftar label menu integrasi yang SUDAH aktif sehingga tidak diberi label "Segera" di panel fitur.
| Label yang bisa diberi "Segera": lihat Navigation::SEGERA (Toko Aplikasi, SmartLink e-Banking, SmartLink Virtual Account,
| SmartLink e-Payment, SmartLink e-Commerce, Check In, e-Faktur Coretax, Analisa AI).
| Contoh bila Midtrans sudah live: 'segera_aktif' => ['SmartLink e-Payment'],
*/
return [
    'segera_aktif' => [],
];
