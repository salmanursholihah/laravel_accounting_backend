<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class WorkOrderAdditionLine extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'work_order_addition_lines';

    protected $guarded = [];

    protected $casts = ['qty' => 'decimal:4', 'nilai' => 'decimal:4'];
}
