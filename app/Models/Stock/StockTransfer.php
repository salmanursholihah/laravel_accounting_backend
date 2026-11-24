<?php

namespace App\Models\Stock;

use App\Services\Platform\Tenancy\BelongsToCompany;
use App\Models\Platform\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockTransfer extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'stock_transfers';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(StockTransferLine::class, 'stock_transfer_id')->orderBy('line_no');
    }
}
