<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PaymentOrderLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'payment_order_lines';

    protected $guarded = [];

    protected $casts = ['nominal' => 'decimal:4'];
}
