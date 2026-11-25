<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemUnitConversion extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'item_unit_conversions';

    protected $guarded = [];

    protected $casts = ['rasio_ke_dasar' => 'decimal:6'];
}
