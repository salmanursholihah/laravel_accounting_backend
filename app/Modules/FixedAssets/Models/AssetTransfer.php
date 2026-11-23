<?php

namespace App\Modules\FixedAssets\Models;

use App\Modules\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Riwayat Pindah Aset (hanya ditambah, tanpa jurnal). */
class AssetTransfer extends Model
{
    use BelongsToCompany;

    protected $table = 'asset_transfers';

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['tanggal' => 'date'];
}
