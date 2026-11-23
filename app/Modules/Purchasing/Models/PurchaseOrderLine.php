<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'purchase_orders_lines';
    protected $guarded = [];
}
