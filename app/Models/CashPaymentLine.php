<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CashPaymentLine extends Model
{
    use BelongsToCompany;

    protected $table = 'cash_payments_lines';

    public $timestamps = false;

    protected $guarded = [];
}
