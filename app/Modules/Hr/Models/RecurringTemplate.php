<?php

namespace App\Modules\Hr\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringTemplate extends Model
{
    use BelongsToCompany;

    protected $table = 'recurring_templates';

    protected $guarded = [];

    protected $casts = ['template_json' => 'array', 'mulai' => 'date', 'selesai' => 'date', 'run_berikut' => 'date', 'terakhir_run' => 'date', 'interval' => 'integer'];
}
