<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use DomainException;

/**
 * Review Admin atas RAB Tahunan yang diajukan staf divisi (B31 tahap 2).
 *
 * Saat tahap review (config rab.tahap_staf) sedang bergiliran, penyetuju tahap itu boleh MENGUBAH isi RAB (item, harga, spesifikasi,
 * volume, cadangan, keterangan) tanpa menarik pengajuan. Yang tetap: status, ronde, tahap aktif, pembuat, divisi, tahun, judul, dan kode akun
 * (kode akun tetap tugas Akuntan). Semua perubahan tercatat di Log Aktivitas dengan total sebelum dan sesudah.
 * Bukan pengaju/pembuat (aturan "tidak memutuskan milik sendiri" tetap berlaku).
 */
class BudgetPlanReview
{
    public function __construct(private AuditLogger $audit, private BudgetRequestService $workflow)
    {
    }

    /** Boleh mengubah isi RAB sebagai reviewer sekarang? */
    public function mayReview(BudgetRequest $req, User $user): bool
    {
        if ($req->jenis !== BudgetRequest::TAHUNAN || $req->status !== BudgetRequest::MENUNGGU) {
            return false;
        }
        $step = $this->workflow->activeStep($req);

        return $step !== null && self::isReviewStep($step->kode)
            && $step->role_nama === $this->workflow->roleNameOf($user) && ! $this->workflow->isAuthor($req, $user);
    }

    /** Kode tahap yang termasuk tahap review staf (config rab.tahap_staf). */
    public static function isReviewStep(?string $kode): bool
    {
        return $kode !== null && in_array($kode, array_column((array) config('rab.tahap_staf', []), 'kode'), true);
    }

    /**
     * Terapkan perubahan reviewer. Dipanggil di dalam transaksi pemanggil dengan baris RAB sudah terkunci.
     *
     * @param array{keterangan?:?string,cadangan_persen?:int|string|null,items:array<int,array>} $d
     *
     * @throws DomainException
     */
    public function apply(BudgetRequest $req, array $d, User $user): BudgetRequest
    {
        $plans = app(BudgetPlanService::class);
        $persen = str_replace(',', '.', trim((string) ($d['cadangan_persen'] ?? '0')));
        $persen = $persen === '' ? '0' : $persen;
        if (! preg_match('/^\d{1,3}(\.\d{1,4})?$/', $persen) || bccomp($persen, '100', 4) > 0) {
            throw new DomainException('Persen cadangan harus angka 0 sampai 100.');
        }
        $persen = bcadd($persen, '0', 4);

        $existing = BudgetRequestItem::query()->where('budget_request_id', $req->id)->get()->keyBy('id')->all();
        $items = $plans->normalizeItems($d['items'] ?? [], false, $existing); // false: kode akun yang sudah ada dijaga, tidak bisa diubah reviewer
        $sub = array_reduce($items, fn (string $c, array $i) => bcadd($c, $i['jumlah'], 4), '0.0000');
        $grand = bcadd($sub, bcdiv(bcmul($sub, $persen, 4), '100', 4), 4);
        $before = ['total' => (string) $req->total, 'item' => count($existing), 'cadangan_persen' => (string) $req->cadangan_persen];

        $req->forceFill([
            'keterangan' => $this->blankToNull($d['keterangan'] ?? null), 'cadangan_persen' => $persen, 'total' => $grand, 'updated_by' => $user->getKey(),
        ])->save();
        $plans->writeItems($req, $items, $existing);

        $konflik = $plans->revisionConflicts($req); // revisi: item yang sudah dipakai RAB Bulanan tetap terkunci
        if ($konflik !== []) {
            throw new DomainException($konflik[0]);
        }
        $this->audit->log(BudgetRequestService::DOC, (int) $req->id, 'review_update', $before, ['total' => $grand, 'item' => count($items), 'cadangan_persen' => $persen, 'ronde' => $req->ronde], null, null, (int) $user->getKey());

        return $req;
    }

    private function blankToNull(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
