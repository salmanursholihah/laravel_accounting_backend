<?php

namespace App\Models\Sales;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesReceiptAllocation extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_receipt_allocations';

    protected $guarded = [];
}
