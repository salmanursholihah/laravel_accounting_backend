<?php

namespace App\Modules\Purchasing\Models;

use App\Modules\Platform\Models\Concerns\HasPublicId;
use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'purchase_orders';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'tanggal_diharapkan' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class, 'purchase_order_id')->orderBy('line_no');
    }
}
