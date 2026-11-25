<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Brand extends Model
{
    use BelongsToCompany;

    protected $table = 'brands';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
