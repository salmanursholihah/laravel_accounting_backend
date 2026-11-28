<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PriceAdjustment extends Model
{
    use BelongsToCompany;

    protected $table = 'price_adjustments';

    protected $guarded = [];

    protected $casts = ['is_aktif' => 'boolean', 'tanggal_mulai' => 'date', 'tanggal_selesai' => 'date'];

    public function lines(): HasMany
    {
        return $this->hasMany(PriceAdjustmentLine::class, 'price_adjustment_id')->orderBy('id');
    }
}
