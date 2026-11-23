<?php

namespace App\Modules\Stock\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockOpnameOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'stock_opname_orders_lines';
    protected $guarded = [];
    protected $casts = ['qty_sistem' => 'decimal:4'];
}
