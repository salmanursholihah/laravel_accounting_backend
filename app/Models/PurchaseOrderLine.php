<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'purchase_orders_lines';
    protected $guarded = [];
}
