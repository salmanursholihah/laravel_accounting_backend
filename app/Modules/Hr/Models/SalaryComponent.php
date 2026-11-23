<?php

namespace App\Modules\Hr\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalaryComponent extends Model
{
    use BelongsToCompany;

    protected $table = 'salary_components';

    protected $guarded = [];

    protected $casts = ['kena_pajak' => 'boolean', 'is_aktif' => 'boolean'];
}
