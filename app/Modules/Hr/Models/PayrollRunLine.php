<?php

namespace App\Modules\Hr\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRunLine extends Model
{
    use BelongsToCompany;

    protected $table = 'payroll_run_lines';

    public $timestamps = false;

    protected $guarded = [];


}
