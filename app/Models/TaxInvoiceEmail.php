<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class TaxInvoiceEmail extends Model
{
    use BelongsToCompany;

    protected $table = 'tax_invoice_emails';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date'];
}
