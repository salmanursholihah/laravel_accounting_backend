<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Satu tahap persetujuan pada satu ronde pengajuan. Riwayat ronde lama tetap tersimpan. */
class BudgetRequestApproval extends Model
{
    use BelongsToCompany;

    public const MENUNGGU = 'menunggu';
    public const DISETUJUI = 'disetujui';
    public const DITOLAK = 'ditolak';
    public const DILEWATI = 'dilewati';
    public const BATAL = 'batal';

    protected $table = 'budget_request_approvals';

    protected $guarded = [];

    protected $casts = ['ronde' => 'integer', 'urutan' => 'integer', 'keputusan_pada' => 'datetime'];
}
