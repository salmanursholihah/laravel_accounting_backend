<?php

namespace App\Support\Web;

use App\Services\Stock\Masters\StockMasterService;

/**
 * Definisi layar Web untuk master stok (satuan, merek, kategori barang, gudang, barang).
 * Aturan validasi dan logika tetap di StockMasterService (sama dengan API); di sini hanya tampilan:
 * slug URL, kolom daftar, dan isian formulir. Isian yang tidak tampil di formulir dipertahankan nilainya saat Ubah.
 */
final class StockMasterScreens
{
    /** @return array<string, array{slug:string, title:string, fitur:string, columns:list<array{0:string,1:string}>, fields:list<array<string,mixed>>}> */
    public static function all(): array
    {
        $code = [
            ['name' => 'kode', 'label' => 'Kode', 'type' => 'text', 'max' => 40, 'required' => true, 'hint' => 'Huruf, angka, titik, strip, garis miring.'],
            ['name' => 'nama', 'label' => 'Nama', 'type' => 'text', 'max' => 200, 'required' => true],
        ];

        return [
            'units' => ['slug' => 'satuan', 'title' => 'Satuan Barang', 'columns' => [['kode', 'Kode'], ['nama', 'Nama']], 'fields' => $code],
            'brands' => ['slug' => 'merek', 'title' => 'Merek Barang', 'columns' => [['kode', 'Kode'], ['nama', 'Nama']], 'fields' => $code],
            'item-categories' => ['slug' => 'kategori-barang', 'title' => 'Kategori Barang', 'columns' => [['kode', 'Kode'], ['nama', 'Nama']],
                'fields' => array_merge($code, [['name' => 'parent_id', 'label' => 'Kategori induk', 'type' => 'select', 'options' => 'parents', 'placeholder' => '— Tanpa induk —']])],
            'warehouses' => ['slug' => 'gudang', 'title' => 'Gudang', 'columns' => [['kode', 'Kode'], ['nama', 'Nama'], ['alamat', 'Alamat']],
                'fields' => array_merge($code, [
                    ['name' => 'alamat', 'label' => 'Alamat', 'type' => 'textarea'],
                    ['name' => 'is_default', 'label' => 'Gudang utama', 'type' => 'checkbox'],
                ])],
            'items' => ['slug' => 'barang', 'title' => 'Barang & Jasa', 'columns' => [['kode', 'Kode'], ['nama', 'Nama'], ['tipe', 'Jenis'], ['harga_jual', 'Harga jual']],
                'fields' => array_merge($code, [
                    ['name' => 'tipe', 'label' => 'Jenis', 'type' => 'select', 'options' => 'tipe', 'required' => true],
                    ['name' => 'unit_id', 'label' => 'Satuan dasar', 'type' => 'select', 'options' => 'units', 'required' => true, 'placeholder' => '— Pilih satuan —'],
                    ['name' => 'category_id', 'label' => 'Kategori', 'type' => 'select', 'options' => 'categories', 'placeholder' => '— Tanpa kategori —'],
                    ['name' => 'brand_id', 'label' => 'Merek', 'type' => 'select', 'options' => 'brands', 'placeholder' => '— Tanpa merek —'],
                    ['name' => 'harga_jual', 'label' => 'Harga jual', 'type' => 'number', 'step' => '0.01', 'min' => 0],
                    ['name' => 'harga_beli_standar', 'label' => 'Harga beli standar', 'type' => 'number', 'step' => '0.01', 'min' => 0],
                    ['name' => 'barcode', 'label' => 'Barcode', 'type' => 'text', 'max' => 60],
                ])],
        ];
    }

    /** @return array{slug:string, title:string, fitur:string, columns:array, fields:array}|null */
    public static function get(string $res): ?array
    {
        $s = self::all()[$res] ?? null;

        return $s ? $s + ['fitur' => StockMasterService::RESOURCES[$res][2]] : null;
    }

    /** Isian yang tampil di formulir (selain is_aktif) dipakai untuk menyaring data sebelum disimpan. */
    public static function fieldNames(string $res): array
    {
        return array_column(self::all()[$res]['fields'], 'name');
    }
}
