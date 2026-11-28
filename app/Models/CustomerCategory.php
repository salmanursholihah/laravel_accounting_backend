<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CustomerCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'customer_categories';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean', 'level_harga_default' => 'integer'];
}
