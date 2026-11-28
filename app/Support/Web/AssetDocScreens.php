<?php

namespace App\Support\Web;

use App\Services\FixedAssets\Changes\AssetChangeService;
use App\Services\FixedAssets\Disposal\AssetDisposalService;

/**
 * Konfigurasi dokumen Aset Tetap di panel Web (Perubahan Aset Tetap, Disposisi Aset Tetap), dipakai AssetDocumentController.
 * Dokumen baru dengan pola yang sama (draf + pratinjau + Posting/Void) = satu entri di sini dan satu baris menu.
 *
 * Jenis kolom isian: money0 = nominal wajib (kosong dianggap 0), money = nominal opsional, int = bilangan bulat opsional,
 * account = pilihan akun (tipe akun dalam 'tipe'). Rincian: [label, kunci titik pada hasil present(), jenis: money|text|account].
 */
class AssetDocScreens
{
    public static function all(): array
    {
        return [
            'asset_change' => [
                'judul' => 'Perubahan Aset Tetap', 'fitur' => 'perubahan_aset_tetap', 'prefix' => 'aset-tetap/perubahan',
                'service' => AssetChangeService::class, 'amount' => 'tambah_harga', 'amount_label' => 'Tambahan harga',
                'fields' => [
                    ['key' => 'tambah_harga', 'label' => 'Tambahan harga perolehan', 'type' => 'money0', 'hint' => 'Boleh 0 bila hanya koreksi umur atau residu.'],
                    ['key' => 'umur_baru', 'label' => 'Umur manfaat baru (bulan)', 'type' => 'int', 'hint' => 'Kosong = umur tidak berubah.'],
                    ['key' => 'residu_baru', 'label' => 'Nilai residu baru', 'type' => 'money', 'hint' => 'Kosong = residu tidak berubah.'],
                    ['key' => 'akun_sumber_id', 'label' => 'Akun sumber dana', 'type' => 'account', 'tipe' => ['asset', 'liability'], 'hint' => 'Kas/bank atau utang. Wajib bila ada tambahan harga.'],
                ],
                'detail' => [
                    ['Tambahan harga', 'tambah_harga', 'money'], ['Akun sumber dana', 'akun_sumber_id', 'account'],
                    ['Umur baru (bulan)', 'umur_baru', 'text'], ['Residu baru', 'residu_baru', 'money'],
                    ['Harga sebelum', 'sebelum.harga', 'money'], ['Harga sesudah', 'sesudah.harga', 'money'],
                    ['Umur sebelum (bulan)', 'sebelum.umur', 'text'], ['Umur sesudah (bulan)', 'sesudah.umur', 'text'],
                    ['Residu sebelum', 'sebelum.residu', 'money'], ['Residu sesudah', 'sesudah.residu', 'money'],
                    ['Akumulasi saat diubah', 'akumulasi_saat_ubah', 'money'],
                ],
            ],
            'asset_disposal' => [
                'judul' => 'Disposisi Aset Tetap', 'fitur' => 'disposisi_aset_tetap', 'prefix' => 'aset-tetap/disposisi',
                'service' => AssetDisposalService::class, 'amount' => 'nilai_pelepasan', 'amount_label' => 'Nilai pelepasan',
                'fields' => [
                    ['key' => 'nilai_pelepasan', 'label' => 'Nilai pelepasan (hasil penjualan)', 'type' => 'money0', 'hint' => '0 = dihapus tanpa hasil (dicatat sebagai rugi).'],
                    ['key' => 'akun_penerimaan_id', 'label' => 'Akun penerimaan', 'type' => 'account', 'tipe' => ['asset'], 'hint' => 'Kas/bank atau piutang. Wajib bila nilai pelepasan lebih dari 0.'],
                ],
                'detail' => [
                    ['Nilai pelepasan', 'nilai_pelepasan', 'money'], ['Akun penerimaan', 'akun_penerimaan_id', 'account'],
                    ['Harga perolehan', 'harga_perolehan', 'money'], ['Akumulasi penyusutan', 'akumulasi', 'money'],
                    ['Nilai buku', 'nilai_buku', 'money'], ['Laba/(rugi) pelepasan', 'laba_rugi', 'money'],
                ],
            ],
        ];
    }

    public static function get(string $doc): array
    {
        return self::all()[$doc] ?? abort(404);
    }
}
