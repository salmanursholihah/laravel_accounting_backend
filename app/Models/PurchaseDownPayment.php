<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class PurchaseDownPayment extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'purchase_down_payments';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];
}
