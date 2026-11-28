<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SupplierPrice extends Model
{
    use BelongsToCompany;

    protected $table = 'supplier_prices';

    protected $guarded = [];

    protected $casts = ['berlaku_dari' => 'date', 'berlaku_sampai' => 'date'];
}
