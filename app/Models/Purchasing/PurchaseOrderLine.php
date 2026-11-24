<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'purchase_orders_lines';
    protected $guarded = [];
}
