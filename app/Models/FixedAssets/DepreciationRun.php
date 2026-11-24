<?php

namespace App\Models\FixedAssets;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DepreciationRun extends Model
{
    use BelongsToCompany;

    protected $table = 'depreciation_runs';

    protected $guarded = [];
}
