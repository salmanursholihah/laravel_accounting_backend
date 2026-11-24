<?php

namespace App\Models\CashBank;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CashPaymentLine extends Model
{
    use BelongsToCompany;

    protected $table = 'cash_payments_lines';

    public $timestamps = false;

    protected $guarded = [];
}
