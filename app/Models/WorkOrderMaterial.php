<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class WorkOrderMaterial extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'work_order_materials';

    protected $guarded = [];

    protected $casts = ['qty' => 'decimal:4', 'nilai' => 'decimal:4'];
}
