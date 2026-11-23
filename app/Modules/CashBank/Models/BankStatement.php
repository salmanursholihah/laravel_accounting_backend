<?php

namespace App\Modules\CashBank\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Rekening koran satu rekening bank untuk satu periode. Baris-barisnya ada di bank_statement_lines. */
class BankStatement extends Model
{
    use BelongsToCompany;

    protected $table = 'bank_statements';

    protected $guarded = [];

    protected $casts = ['periode_mulai' => 'date', 'periode_selesai' => 'date'];
}
