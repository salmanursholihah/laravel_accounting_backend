<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Warehouse extends Model
{
    use BelongsToCompany;

    protected $table = 'warehouses';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean', 'is_default' => 'boolean'];
}
