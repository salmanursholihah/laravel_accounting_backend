<?php

namespace App\Modules\Stock\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use App\Modules\Platform\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrderCompletion extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'work_order_completions';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer', 'qty_hasil' => 'decimal:4', 'harga_satuan' => 'decimal:4', 'nilai' => 'decimal:4'];

}
