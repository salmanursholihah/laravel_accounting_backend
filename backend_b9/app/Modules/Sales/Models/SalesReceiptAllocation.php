<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesReceiptAllocation extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_receipt_allocations';

    protected $guarded = [];
}
