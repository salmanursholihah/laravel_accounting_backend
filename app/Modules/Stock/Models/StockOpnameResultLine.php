<?php

namespace App\Modules\Stock\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockOpnameResultLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'stock_opname_results_lines';
    protected $guarded = [];
    protected $casts = ['qty_sistem' => 'decimal:4', 'qty_fisik' => 'decimal:4', 'qty_selisih' => 'decimal:4', 'harga_satuan' => 'decimal:4', 'nilai' => 'decimal:4'];
}
