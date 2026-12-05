<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Satu item barang/jasa pada RAB Tahunan (tahap 2: juga RAB Bulanan). */
class BudgetRequestItem extends Model
{
    use BelongsToCompany;

    public $timestamps = false;

    protected $table = 'budget_request_items';

    protected $guarded = [];

    protected $casts = [
        'urut' => 'integer', 'volume' => 'decimal:4', 'harga_satuan' => 'decimal:4', 'jumlah' => 'decimal:4',
        'bulan_rencana' => 'integer', 'is_online' => 'boolean', 'di_luar_rab' => 'boolean',
    ];

    /** Butir spesifikasi (satu per baris), tanpa baris kosong. @return list<string> */
    public function spesifikasiList(): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/\R/', (string) $this->spesifikasi) ?: []), fn ($v) => $v !== ''));
    }
}
