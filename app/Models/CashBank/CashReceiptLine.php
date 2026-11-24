<?php

namespace App\Models\CashBank;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CashReceiptLine extends Model
{
    use BelongsToCompany;

    protected $table = 'cash_receipts_lines';

    public $timestamps = false;

    protected $guarded = [];
}
