<?php

namespace App\Modules\FixedAssets\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Lokasi aset (pohon lewat parent_id). */
class AssetLocation extends Model
{
    use BelongsToCompany;

    protected $table = 'asset_locations';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
