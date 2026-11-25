<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesQuotationLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'sales_quotations_lines';
    protected $guarded = [];
}
