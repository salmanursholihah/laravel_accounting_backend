<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

class SupplierTransfer extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'supplier_transfers';

    protected $guarded = [];

    protected $casts = [
        'tanggal' => 'date',
        'nominal' => 'decimal:4',
        'biaya_admin' => 'decimal:4',
        'kurs' => 'decimal:6',
        'diposting_pada' => 'datetime',
        'void_pada' => 'datetime',
        'version' => 'integer',
    ];
}
