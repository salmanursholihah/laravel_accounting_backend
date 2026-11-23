<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseReturnLine extends Model
{
    use BelongsToCompany;

    protected $table = 'purchase_returns_lines';
    protected $guarded = [];
    public $timestamps = false;
}
