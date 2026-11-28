<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SupplierCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'supplier_categories';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
