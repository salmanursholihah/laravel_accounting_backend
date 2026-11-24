<?php

namespace App\Models\Hr;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RecurringTemplate extends Model
{
    use BelongsToCompany;

    protected $table = 'recurring_templates';

    protected $guarded = [];

    protected $casts = ['template_json' => 'array', 'mulai' => 'date', 'selesai' => 'date', 'run_berikut' => 'date', 'terakhir_run' => 'date', 'interval' => 'integer'];
}
