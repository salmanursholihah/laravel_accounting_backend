<?php

namespace App\Support\Web;

use App\Services\Accounting\Masters\SimpleMasterService;

/** Definisi layar Web master sederhana: awalan URL, kolom daftar, isian formulir. Aturan ada di SimpleMasterService. */
final class SimpleMasterScreens
{
    /** @return array<string, array{prefix:string, title:string, columns:list<array{0:string,1:string}>, fields:list<array<string,mixed>>}> */
    public static function all(): array
    {
        return [
            'shipping-methods' => ['prefix' => 'perusahaan/pengiriman', 'title' => 'Pengiriman', 'columns' => [['kode', 'Kode'], ['nama', 'Nama'], ['akun_biaya_id', 'Akun biaya']],
                'fields' => [['name' => 'akun_biaya_id', 'label' => 'Akun biaya pengiriman', 'type' => 'select', 'options' => 'akun', 'placeholder' => '— Tanpa akun —']]],
            'fob-terms' => ['prefix' => 'perusahaan/fob', 'title' => 'FOB', 'columns' => [['kode', 'Kode'], ['nama', 'Nama'], ['penanggung_jawab_kirim', 'Penanggung jawab kirim']],
                'fields' => [['name' => 'penanggung_jawab_kirim', 'label' => 'Penanggung jawab kirim', 'type' => 'select', 'options' => 'pj', 'placeholder' => '— Pilih —']]],
            'customer-categories' => ['prefix' => 'penjualan/kategori-pelanggan', 'title' => 'Kategori Pelanggan', 'columns' => [['kode', 'Kode'], ['nama', 'Nama'], ['level_harga_default', 'Level harga']],
                'fields' => [['name' => 'level_harga_default', 'label' => 'Level harga default (1-10)', 'type' => 'number', 'min' => 1, 'max' => 10]]],
            'sales-categories' => ['prefix' => 'penjualan/kategori-penjualan', 'title' => 'Kategori Penjualan', 'columns' => [['kode', 'Kode'], ['nama', 'Nama']], 'fields' => []],
            'supplier-categories' => ['prefix' => 'pembelian/kategori-pemasok', 'title' => 'Kategori Pemasok', 'columns' => [['kode', 'Kode'], ['nama', 'Nama']], 'fields' => []],
        ];
    }

    public static function get(string $res): ?array
    {
        $s = self::all()[$res] ?? null;

        return $s ? $s + ['fitur' => SimpleMasterService::RESOURCES[$res][2]] : null;
    }
}
