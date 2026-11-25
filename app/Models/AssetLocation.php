<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Lokasi aset (pohon lewat parent_id). */
class AssetLocation extends Model
{
    use BelongsToCompany;

    protected $table = 'asset_locations';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
