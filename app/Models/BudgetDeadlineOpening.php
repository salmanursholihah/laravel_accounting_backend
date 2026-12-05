<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Pembukaan kembali usulan untuk satu divisi setelah deadline, dengan alasan tercatat. */
class BudgetDeadlineOpening extends Model
{
    use BelongsToCompany;

    protected $table = 'budget_deadline_openings';

    protected $guarded = [];

    protected $casts = ['tahun' => 'integer', 'division_id' => 'integer', 'sampai' => 'date'];
}
