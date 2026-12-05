<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class Budget extends Model
{
    use BelongsToCompany;

    protected $table = 'budgets';

    protected $guarded = [];

    protected $casts = ['tahun' => 'integer', 'periode' => 'integer', 'nominal' => 'decimal:4', 'is_aktif' => 'boolean'];
}
