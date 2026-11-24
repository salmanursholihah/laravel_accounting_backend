<?php

namespace App\Models\FixedAssets;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DepreciationSchedule extends Model
{
    use BelongsToCompany;

    protected $table = 'depreciation_schedules';

    protected $guarded = [];
    public const UPDATED_AT = null;
}
