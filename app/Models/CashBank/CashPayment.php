<?php

namespace App\Models\CashBank;

use App\Models\Platform\HasPublicId;
use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CashPayment extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'cash_payments';

    protected $guarded = [];

    protected $casts = [
        'tanggal' => 'date',
        'total' => 'decimal:4',
        'kurs' => 'decimal:6',
        'dapat_dikreditkan' => 'boolean',
        'diposting_pada' => 'datetime',
        'void_pada' => 'datetime',
        'version' => 'integer',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(CashPaymentLine::class, 'cash_payment_id')->orderBy('line_no');
    }
}
