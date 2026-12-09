<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class BudgetTransfer extends Model
{
    use BelongsToCompany;

    protected $table = 'budget_transfers';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'nominal' => 'decimal:4'];
}
