<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class GoodsReceiptLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'goods_receipts_lines';
    protected $guarded = [];
}
