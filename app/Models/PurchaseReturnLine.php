<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseReturnLine extends Model
{
    use BelongsToCompany;

    protected $table = 'purchase_returns_lines';
    protected $guarded = [];
    public $timestamps = false;
}
