<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesQuotationLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'sales_quotations_lines';
    protected $guarded = [];
}
