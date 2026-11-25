<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class AssetCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'asset_categories';

    protected $guarded = [];
}
