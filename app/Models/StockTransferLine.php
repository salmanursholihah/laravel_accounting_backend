<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class StockTransferLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'stock_transfers_lines';
    protected $guarded = [];
    protected $casts = ['qty' => 'decimal:4', 'harga_satuan' => 'decimal:4', 'nilai' => 'decimal:4'];
}
