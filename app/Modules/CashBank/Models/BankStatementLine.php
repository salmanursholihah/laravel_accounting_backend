<?php

namespace App\Modules\CashBank\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Satu baris rekening koran. Kredit = uang masuk, debit = uang keluar (sudut pandang bank). status_cocok: belum | otomatis | manual | dikecualikan. */
class BankStatementLine extends Model
{
    use BelongsToCompany;

    protected $table = 'bank_statement_lines';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date'];
}
