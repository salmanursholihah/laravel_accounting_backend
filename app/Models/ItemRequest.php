<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ItemRequest extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'item_requests';

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date', 'kebutuhan_tanggal' => 'date', 'dibuka_pada' => 'datetime', 'ditutup_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(ItemRequestLine::class, 'item_request_id')->orderBy('line_no');
    }
}
