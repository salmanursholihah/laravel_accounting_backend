<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class TaxAssetCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'tax_asset_categories';

    protected $guarded = [];

    protected $casts = ['umur_tahun' => 'integer', 'tarif_garis_lurus' => 'decimal:4', 'tarif_saldo_menurun' => 'decimal:4', 'is_aktif' => 'boolean'];
}
