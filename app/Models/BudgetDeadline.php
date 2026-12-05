<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Batas waktu usulan RAB per tahun anggaran. Hanya mengunci staf divisi (lihat BudgetDeadlineService). */
class BudgetDeadline extends Model
{
    use BelongsToCompany;

    protected $table = 'budget_deadlines';

    protected $guarded = [];

    protected $casts = ['tahun' => 'integer', 'buka_pada' => 'date', 'tutup_pada' => 'date'];
}
