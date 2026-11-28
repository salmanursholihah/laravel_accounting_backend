<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PriceAdjustmentLine extends Model
{
    use BelongsToCompany;

    protected $table = 'price_adjustment_lines';

    protected $guarded = [];
}
