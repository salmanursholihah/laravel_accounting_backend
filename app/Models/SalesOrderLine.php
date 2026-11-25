<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'sales_orders_lines';
    protected $guarded = [];
}
