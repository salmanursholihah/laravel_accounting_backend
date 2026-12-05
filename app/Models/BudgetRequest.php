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

    public const RINGKAS = 'ringkas'; // RAB lama: baris akun + bulan + nominal, langsung diterapkan ke budgets saat final
    public const TAHUNAN = 'tahunan'; // RAB Tahunan berbasis item; acuan RAB Bulanan, TIDAK menulis ke budgets
    public const BULANAN = 'bulanan'; // RAB Bulanan (tahap 2)

    protected $table = 'budget_requests';

    protected $guarded = [];

    protected $casts = [
        'tahun' => 'integer', 'bulan' => 'integer', 'division_id' => 'integer', 'cadangan_persen' => 'decimal:4', 'revisi_dari_id' => 'integer', 'revisi_ke' => 'integer', 'digantikan_oleh_id' => 'integer', 'ronde' => 'integer', 'langkah_aktif' => 'integer', 'total' => 'decimal:4',
        'diajukan_pada' => 'datetime', 'diputuskan_pada' => 'datetime', 'diterapkan_pada' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetRequestLine::class, 'budget_request_id')->orderBy('account_id')->orderBy('periode');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BudgetRequestItem::class, 'budget_request_id')->orderBy('urut');
    }

    public function approvals(): HasMany
    {
        return $this->hasMany(BudgetRequestApproval::class, 'budget_request_id')->orderBy('ronde')->orderBy('urutan');
    }

    /** RAB Tahunan final yang sudah diganti revisi: tetap tersimpan sebagai arsip, bukan acuan lagi. */
    public function isSuperseded(): bool
    {
        return $this->digantikan_oleh_id !== null;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::DRAFT, self::DITOLAK], true);
    }
}
