<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseReturnLine extends Model
{
    use BelongsToCompany;

    protected $table = 'purchase_returns_lines';
    protected $guarded = [];
    public $timestamps = false;
}
