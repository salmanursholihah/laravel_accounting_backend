<?php

namespace App\Models\Sales;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class SalesTarget extends Model
{
    use BelongsToCompany;

    protected $table = 'sales_targets';

    protected $guarded = [];

    protected $casts = ['periode_awal' => 'date', 'periode_akhir' => 'date', 'nilai_target' => 'decimal:4', 'is_aktif' => 'boolean'];
}
