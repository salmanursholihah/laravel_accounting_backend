<?php

namespace App\Modules\Stock\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemRequestLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'item_request_lines';

    protected $guarded = [];

    protected $casts = ['qty' => 'decimal:4', 'qty_dipenuhi' => 'decimal:4'];
}
