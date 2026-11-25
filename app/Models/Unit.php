<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Unit extends Model
{
    use BelongsToCompany;

    protected $table = 'units';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
