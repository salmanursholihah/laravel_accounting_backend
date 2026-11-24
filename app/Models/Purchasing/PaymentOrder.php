<?php

namespace App\Models\Purchasing;

use App\Services\Platform\Tenancy\BelongsToCompany;
use App\Models\Platform\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentOrder extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'payment_orders';

    protected $guarded = [];

    protected $casts = ['tanggal_rencana' => 'date', 'dieksekusi_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(PaymentOrderLine::class, 'payment_order_id')->orderBy('line_no');
    }
}
