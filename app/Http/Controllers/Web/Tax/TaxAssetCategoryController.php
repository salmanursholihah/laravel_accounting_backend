<?php

namespace App\Http\Controllers\Web\Tax;

use App\Http\Controllers\Web\Crud\CrudWebController;
use App\Models\TaxAssetCategory;

/** Kategori Aset Tetap Pajak (kelompok fiskal, umur, tarif). Hanya master referensi: belum dipakai oleh perhitungan penyusutan. */
class TaxAssetCategoryController extends CrudWebController
{
    protected function model(): string { return TaxAssetCategory::class; }

    protected function fitur(): string { return 'kategori_aset_tetap_pajak'; }

    protected function doc(): string { return 'tax_asset_category'; }

    protected function routeBase(): string { return 'web.tax.asset-categories'; }

    protected function judul(): string { return 'Kategori aset tetap pajak'; }

    protected function defaults(): array { return ['is_aktif' => true]; }

    protected function fields(): array
    {
        return [
            ['name' => 'kelompok', 'label' => 'Kelompok', 'type' => 'text', 'required' => true, 'maxlength' => 100],
            ['name' => 'umur_tahun', 'label' => 'Umur (tahun)', 'type' => 'number', 'required' => true, 'min' => 1, 'max' => 99, 'step' => 1],
            ['name' => 'tarif_garis_lurus', 'label' => 'Tarif garis lurus (%)', 'type' => 'number', 'required' => true, 'min' => 0, 'max' => 100, 'step' => '0.0001'],
            ['name' => 'tarif_saldo_menurun', 'label' => 'Tarif saldo menurun (%)', 'type' => 'number', 'min' => 0, 'max' => 100, 'step' => '0.0001', 'hint' => 'Kosongkan bila kelompok tidak memakai saldo menurun.'],
        ];
    }

    protected function columns(): array
    {
        return [
            ['key' => 'kelompok', 'label' => 'Kelompok'],
            ['key' => 'umur_tahun', 'label' => 'Umur (tahun)', 'type' => 'text', 'class' => 'r'],
            ['key' => 'tarif_garis_lurus', 'label' => 'Garis lurus', 'type' => 'rate'],
            ['key' => 'tarif_saldo_menurun', 'label' => 'Saldo menurun', 'type' => 'rate'],
        ];
    }

    protected function rules(?int $id): array
    {
        $rate = ['regex:/^\d{1,3}(\.\d{1,4})?$/', 'numeric', 'between:0,100'];

        return [
            'kelompok' => ['required', 'string', 'max:100'],
            'umur_tahun' => ['required', 'integer', 'between:1,99'],
            'tarif_garis_lurus' => ['required', ...$rate],
            'tarif_saldo_menurun' => ['nullable', ...$rate],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    protected function check(array $d, ?int $id): ?array
    {
        $ada = TaxAssetCategory::query()->where('kelompok', $d['kelompok'])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();

        return $ada ? ['kelompok' => 'Nama kelompok sudah dipakai.'] : null;
    }
}
