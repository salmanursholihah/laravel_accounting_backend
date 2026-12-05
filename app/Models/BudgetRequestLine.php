<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class BudgetRequestLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'budget_request_lines';

    protected $guarded = [];

    protected $casts = ['periode' => 'integer', 'nominal' => 'decimal:4', 'nominal_sebelumnya' => 'decimal:4'];
}
