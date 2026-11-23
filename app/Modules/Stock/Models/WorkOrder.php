<?php

namespace App\Modules\Stock\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use App\Modules\Platform\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrder extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'work_orders';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer', 'tanggal_selesai' => 'date', 'is_selesai' => 'boolean', 'qty_rencana' => 'decimal:4'];

    public function materials(): HasMany
    {
        return $this->hasMany(WorkOrderMaterial::class, 'work_order_id')->orderBy('line_no');
    }
}
