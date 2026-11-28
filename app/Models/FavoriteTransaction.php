<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class FavoriteTransaction extends Model
{
    use BelongsToCompany;

    protected $table = 'favorite_transactions';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
