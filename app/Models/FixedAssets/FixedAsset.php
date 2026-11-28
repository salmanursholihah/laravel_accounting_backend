<?php

namespace App\Models\FixedAssets;

use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class FixedAsset extends Model
{
    use BelongsToCompany;

    protected $table = 'fixed_assets';

    protected $guarded = [];
    // 'date:Y-m-d' agar JSON memuat tanggal murni (bukan ISO UTC yang bisa bergeser sehari di zona waktu Indonesia)
    protected $casts = ['tanggal_perolehan' => 'date:Y-m-d', 'tanggal_mulai_susut' => 'date:Y-m-d', 'tanggal_dilepas' => 'date:Y-m-d'];
}
