<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesDownPayment extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'sales_down_payments';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'berlaku_sampai' => 'date', 'tanggal_kirim_diminta' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];
}
