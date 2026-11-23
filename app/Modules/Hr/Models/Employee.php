<?php

namespace App\Modules\Hr\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use BelongsToCompany;

    protected $table = 'employees';

    protected $guarded = [];

    protected $casts = ['tanggal_masuk' => 'date'];
}
