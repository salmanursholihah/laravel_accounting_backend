<?php

namespace App\Models\Purchasing;

use App\Models\Platform\HasPublicId;
use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GoodsReceipt extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'goods_receipts';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'tanggal_diharapkan' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(GoodsReceiptLine::class, 'goods_receipt_id')->orderBy('line_no');
    }
}
