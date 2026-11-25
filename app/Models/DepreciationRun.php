<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DepreciationRun extends Model
{
    use BelongsToCompany;

    protected $table = 'depreciation_runs';

    protected $guarded = [];
}
