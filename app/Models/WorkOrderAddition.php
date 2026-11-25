<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkOrderAddition extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'work_order_additions';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(WorkOrderAdditionLine::class, 'work_order_addition_id')->orderBy('line_no');
    }
}
