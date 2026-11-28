<?php

namespace App\Http\Controllers\Web\Reports\Concerns;

use App\Models\AccountingPeriod;
use App\Services\Accounting\Periods\PeriodService;
use Illuminate\Validation\ValidationException;

/** Pemilihan periode akuntansi untuk laporan keuangan. AccountingPeriod sudah terfilter perusahaan aktif (BelongsToCompany). */
trait ResolvesPeriods
{
    /** @return array<int,string> id => "Maret 2026" (+ tanda bila ditutup) */
    protected function periodOptions(): array
    {
        return AccountingPeriod::query()->orderBy('tanggal_mulai')->get()
            ->mapWithKeys(fn (AccountingPeriod $p) => [
                (int) $p->getKey() => $p->tanggal_mulai->copy()->locale('id')->translatedFormat('F Y') . ($p->status === 'closed' ? ' (ditutup)' : ''),
            ])->all();
    }

    /** Periode pilihan pengguna; tanpa pilihan = periode hari ini, atau periode terakhir. Id milik perusahaan lain = galat validasi. */
    protected function resolvePeriod(?int $id, string $field = 'period_id'): ?AccountingPeriod
    {
        if ($id !== null) {
            $p = AccountingPeriod::query()->find($id);
            if ($p === null) {
                throw ValidationException::withMessages([$field => 'Periode tidak ditemukan.']);
            }

            return $p;
        }

        return app(PeriodService::class)->periodFor(now()->toDateString())
            ?? AccountingPeriod::query()->orderByDesc('tanggal_mulai')->first();
    }
}
