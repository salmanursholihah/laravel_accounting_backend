<?php

namespace App\Services\Integration;

use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Toko Aplikasi: katalog layanan tambahan Kasira beserta statusnya untuk perusahaan aktif. Hanya membaca; tiap kartu menautkan
 * ke halaman pengaturan layanan itu. Tidak ada pembelian atau langganan di sini.
 */
class AppCatalogService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** @return list<array{nama:string, deskripsi:string, fitur:string, route:string, status:string, tone:string, grup:string}> */
    public function items(): array
    {
        $cid = $this->current->id();
        $midtrans = DB::table('integration_configs')->where('company_id', $cid)->where('provider', 'midtrans')->whereIn('status', ['aktif', 'active'])->exists();
        $toko = DB::table('ecommerce_connections')->where('company_id', $cid)->where('status', 'aktif')->count();
        $npwp = (string) DB::table('companies')->where('id', $cid)->value('npwp') !== '';
        $ai = DB::table('ai_configs')->where('company_id', $cid)->where('status', 'aktif')->exists();

        $aktif = fn (bool $v, string $on = 'Aktif', string $off = 'Belum aktif') => $v ? [$on, 'ok'] : [$off, 'off'];

        $rows = [
            ['Pembayaran', 'SmartLink e-Payment', 'Kirim tautan pembayaran ke pelanggan lewat Midtrans; pelunasan faktur tercatat otomatis.', 'smartlink_e_payment', 'web.cashbank.epayment.index', $aktif($midtrans)],
            ['Pembayaran', 'SmartLink Virtual Account & QRIS', 'Buat nomor Virtual Account bank atau QRIS untuk faktur penjualan.', 'smartlink_virtual_account', 'web.cashbank.va.index', $aktif($midtrans)],
            ['Penjualan', 'SmartLink e-Commerce', 'Hubungkan toko online sendiri; pesanan masuk menjadi Pesanan Penjualan.', 'smartlink_e_commerce', 'web.sales.ecommerce.index', $aktif($toko > 0, $toko . ' toko aktif')],
            ['Penjualan', 'Check In', 'Catat kunjungan petugas lapangan lengkap dengan lokasi.', 'check_in', 'web.sales.check-ins.index', ['Tersedia', 'ok']],
            ['Pajak', 'Email Faktur Pajak', 'Kirim faktur pajak penjualan ke email pelanggan.', 'email_faktur_pajak', 'web.tax.invoice-emails.index', ['Tersedia', 'ok']],
            ['Pajak', 'e-Faktur Coretax', 'Siapkan berkas XML faktur pajak keluaran untuk diunggah ke Coretax.', 'e_faktur_ctas', 'web.tax.ctas.index', $aktif($npwp, 'Siap', 'NPWP belum diisi')],
            ['Laporan', 'Analisa AI', 'Tanya data usaha dengan bahasa biasa; jawaban dari ringkasan angka usaha.', 'analisa_ai', 'web.reports.ai.index', $aktif($ai)],
        ];

        return array_map(fn (array $r) => [
            'grup' => $r[0], 'nama' => $r[1], 'deskripsi' => $r[2], 'fitur' => $r[3], 'route' => $r[4], 'status' => $r[5][0], 'tone' => $r[5][1],
        ], $rows);
    }
}
