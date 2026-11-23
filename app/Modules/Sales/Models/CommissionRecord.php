<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CommissionRecord extends Model
{
    use BelongsToCompany;

    protected $table = 'commission_records';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'dasar_nominal' => 'decimal:4', 'persen' => 'decimal:6', 'nominal' => 'decimal:4'];
}
