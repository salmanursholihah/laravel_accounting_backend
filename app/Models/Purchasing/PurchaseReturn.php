<?php

namespace App\Models\Purchasing;

use App\Models\Platform\HasPublicId;
use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReturn extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'purchase_returns';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'version' => 'integer', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class, 'purchase_return_id')->orderBy('line_no');
    }
}
