<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ShippingMethod extends Model
{
    use BelongsToCompany;

    protected $table = 'shipping_methods';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
