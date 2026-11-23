<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class GoodsReceiptLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'goods_receipts_lines';
    protected $guarded = [];
}
