<?php

namespace App\Models\Sales;

use App\Models\Platform\HasPublicId;
use App\Services\Platform\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SalesQuotation extends Model
{
    use BelongsToCompany, HasPublicId;

    protected $table = 'sales_quotations';
    protected $guarded = [];
    protected $casts = ['tanggal' => 'date', 'berlaku_sampai' => 'date', 'tanggal_kirim_diminta' => 'date', 'diposting_pada' => 'datetime', 'void_pada' => 'datetime', 'version' => 'integer'];

    public function lines(): HasMany
    {
        return $this->hasMany(SalesQuotationLine::class, 'sales_quotation_id')->orderBy('line_no');
    }
}
