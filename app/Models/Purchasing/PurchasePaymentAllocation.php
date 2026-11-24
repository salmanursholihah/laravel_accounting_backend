<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchasePaymentAllocation extends Model
{
    use BelongsToCompany;

    protected $table = 'purchase_payment_allocations';

    protected $guarded = [];
}
