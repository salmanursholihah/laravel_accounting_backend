<?php

namespace App\Modules\FixedAssets\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Perubahan Aset Tetap (renovasi, koreksi umur, perubahan residu). Draft -> Posted -> Void. */
class AssetChange extends Model
{
    use BelongsToCompany;

    protected $table = 'asset_changes';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'version' => 'integer', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime'];
}
