<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesDeliveryLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;
    protected $table = 'sales_deliveries_lines';
    protected $guarded = [];
}
