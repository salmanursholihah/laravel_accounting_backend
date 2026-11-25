<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ItemCategory extends Model
{
    use BelongsToCompany;

    protected $table = 'item_categories';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
