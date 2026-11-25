<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchasePaymentAllocation extends Model
{
    use BelongsToCompany;

    protected $table = 'purchase_payment_allocations';

    protected $guarded = [];
}
