<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_categories';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
