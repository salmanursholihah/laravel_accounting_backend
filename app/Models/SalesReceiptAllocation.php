<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesReceiptAllocation extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_receipt_allocations';

    protected $guarded = [];
}
