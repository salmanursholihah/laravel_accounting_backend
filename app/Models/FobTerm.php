<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class FobTerm extends Model
{
    use BelongsToCompany;

    protected $table = 'fob_terms';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean'];
}
