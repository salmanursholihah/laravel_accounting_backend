<?php

namespace App\Models\FixedAssets;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AssetCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'asset_categories';

    protected $guarded = [];
}
