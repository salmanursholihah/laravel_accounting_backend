<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemRequestLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'item_request_lines';

    protected $guarded = [];

    protected $casts = ['qty' => 'decimal:4', 'qty_dipenuhi' => 'decimal:4'];
}
