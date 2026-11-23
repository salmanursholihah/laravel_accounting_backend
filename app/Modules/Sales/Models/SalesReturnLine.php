<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesReturnLine extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_returns_lines';
    protected $guarded = [];
    public $timestamps = false;
}
