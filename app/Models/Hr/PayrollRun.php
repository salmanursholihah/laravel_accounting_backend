<?php

namespace App\Models\Hr;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollRun extends Model
{
    use BelongsToCompany;

    protected $table = 'payroll_runs';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'tanggal_bayar' => 'date', 'version' => 'integer', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(PayrollRunLine::class, 'payroll_run_id')->orderBy('line_no');
    }
}
