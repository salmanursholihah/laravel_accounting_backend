<?php

namespace App\Models\Sales;

use App\Models\Platform\HasPublicId;
use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReceipt extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'sales_receipts';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'version' => 'integer', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime'];

    public function allocations(): HasMany
    {
        return $this->hasMany(SalesReceiptAllocation::class, 'sales_receipt_id')->orderBy('id');
    }
}
