<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class CommissionRule extends Model
{
    use BelongsToCompany;

    protected $table = 'commission_rules';

    protected $guarded = [];

    protected $casts = ['persen' => 'decimal:6', 'berlaku_dari' => 'date', 'berlaku_sampai' => 'date', 'is_aktif' => 'boolean'];
}
