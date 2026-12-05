<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetRequest;
use App\Models\Division;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * B31 batch C: menjaga nama divisi yang sudah dipakai anggaran RAB Bulanan.
 * Anggaran hasil RAB Bulanan bernama "RAB {tahun} - {nama divisi}" (BudgetRequestService::monthlyBudgetName), dan Monitor Anggaran
 * memfilter per divisi lewat nama itu. Mengganti nama divisi akan membuat RAB Bulanan berikutnya menulis ke nama anggaran baru
 * (anggaran terpecah) dan filter divisi tidak lagi menemukan anggaran lama. Karena itu nama dikunci selama ada RAB Bulanan
 * yang menunggu atau sudah disetujui; kode divisi dan status aktif tetap bebas diubah.
 */
class DivisionRenameGuard
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** Pesan galat bila nama tidak boleh diganti, atau null bila boleh. */
    public function blocker(Division $division, string $namaBaru): ?string
    {
        if (trim($namaBaru) === trim((string) $division->nama)) {
            return null;
        }

        $n = DB::table('budget_requests')->where('company_id', $this->current->id())->where('division_id', $division->id)
            ->where('jenis', BudgetRequest::BULANAN)->whereIn('status', [BudgetRequest::MENUNGGU, BudgetRequest::DISETUJUI])->count();
        if ($n === 0) {
            return null;
        }

        return "Nama divisi tidak bisa diganti: sudah ada {$n} RAB Bulanan (menunggu atau disetujui) yang nama anggarannya memakai nama \"{$division->nama}\". "
            . 'Mengganti nama akan memecah anggaran divisi dan filter Monitor Anggaran. Ubah kode atau nonaktifkan divisi bila perlu.';
    }
}
