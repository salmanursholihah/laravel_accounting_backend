<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Pengajuan Anggaran (RAB). Status: draft -> menunggu -> disetujui | ditolak (ditolak/draft boleh diubah lalu diajukan ulang). */
class BudgetRequest extends Model
{
    use BelongsToCompany;

    public const DRAFT = 'draft';
    public const MENUNGGU = 'menunggu';
    public const DISETUJUI = 'disetujui';
    public const DITOLAK = 'ditolak';

    protected $table = 'budget_requests';

    protected $guarded = [];

    protected $casts = [
        'tahun' => 'integer', 'ronde' => 'integer', 'langkah_aktif' => 'integer', 'total' => 'decimal:4',
        'diajukan_pada' => 'datetime', 'diputuskan_pada' => 'datetime', 'diterapkan_pada' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetRequestLine::class, 'budget_request_id')->orderBy('account_id')->orderBy('periode');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(BudgetRequestApproval::class, 'budget_request_id')->orderBy('ronde')->orderBy('urutan');
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::DITOLAK], true);
    }
}
