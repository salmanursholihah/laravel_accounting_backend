<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesDeliveryLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'sales_deliveries_lines';
    protected $guarded = [];
}
