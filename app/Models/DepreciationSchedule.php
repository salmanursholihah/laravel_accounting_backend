<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DepreciationSchedule extends Model
{
    use BelongsToCompany;

    protected $table = 'depreciation_schedules';

    protected $guarded = [];
    public const UPDATED_AT = null;
}
