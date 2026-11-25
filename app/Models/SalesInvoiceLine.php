<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesInvoiceLine extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_invoices_lines';

    protected $guarded = [];

    public $timestamps = false;}
