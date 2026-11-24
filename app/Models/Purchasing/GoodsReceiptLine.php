<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class GoodsReceiptLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'goods_receipts_lines';
    protected $guarded = [];
}
