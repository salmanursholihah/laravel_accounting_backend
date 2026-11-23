<?php

namespace App\Modules\Sales\Models;

use App\Modules\Platform\Models\Concerns\HasPublicId;
use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesReturn extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'sales_returns';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'version' => 'integer', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class, 'sales_return_id')->orderBy('line_no');
    }
}
