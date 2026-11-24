<?php

namespace App\Models\Hr;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryComponent extends Model
{
    use BelongsToCompany;

    protected $table = 'salary_components';

    protected $guarded = [];

    protected $casts = ['kena_pajak' => 'boolean', 'is_aktif' => 'boolean'];
}
