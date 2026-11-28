<?php

namespace App\Services\Accounting\Posting;

use App\Models\ApprovalRule;
use App\Models\Journal;
use App\Models\User;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Ledger\JournalService;
use App\Services\Accounting\Numbering\NumberingService;
use App\Services\Accounting\Periods\PeriodService;
use App\Services\Accounting\Support\Money;
use App\Services\Accounting\Tax\TaxCalculator;
use App\Services\Platform\Access\PermissionChecker;
use DomainException;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Pratinjau Jurnal (Tahap 7): menjalankan urutan ALG-02 yang sama dengan PostingOrchestrator::post()
 * (nomor, pajak, stok, mesin jurnal ALG-04, 8 validasi jurnal), lalu MEMBATALKAN seluruh transaksi database.
 * Tidak ada nomor, draft, jurnal, mutasi stok, saldo ringkas, audit, atau outbox yang tersisa.
 *
 * Draft yang diisi di form belum tersimpan, jadi $makeDraft membuat (atau memperbarui) draft DI DALAM transaksi
 * pratinjau; semuanya ikut dibatalkan.
 */
class PostingPreviewService
{
    public function __construct(
        private PostingHandlerRegistry $handlers,
        private PermissionChecker $permissions,
        private PeriodService $periods,
        private NumberingService $numbering,
        private TaxCalculator $taxes,
        private StockMovementApplier $stock,
        private JournalRuleEngine $engine,
        private JournalService $journals,
        private ApprovalService $approvals,
    ) {
    }

    /**
     * @param callable():int $makeDraft membuat/memperbarui draft dan mengembalikan id-nya (dijalankan di dalam transaksi pratinjau)
     * @return array{ok: bool, error: ?string, approval: bool, nomor: ?string, journals: list<array>, note: ?string}
     */
    public function dryRun(string $docType, callable $makeDraft, User $user): array
    {
        $out = ['ok' => false, 'error' => null, 'approval' => false, 'nomor' => null, 'journals' => [], 'note' => null];

        DB::beginTransaction();
        try {
            $docId = (int) $makeDraft();
            $out = $this->simulate($docType, $docId, $user, $out);
        } catch (DomainException $e) {
            $out['error'] = $e->getMessage();
        } catch (Throwable $e) {
            report($e);
            $out['error'] = 'Pratinjau gagal dibuat. Periksa isian form, lalu coba lagi.';
        } finally {
            DB::rollBack(); // selalu: pratinjau tidak boleh meninggalkan data apa pun
        }

        return $out;
    }

    /** Untuk draft yang sudah tersimpan (halaman show): simulasi lalu batalkan. */
    public function dryRunSaved(string $docType, int $docId, User $user): array
    {
        return $this->dryRun($docType, fn () => $docId, $user);
    }

    private function simulate(string $docType, int $docId, User $user, array $out): array
    {
        $h = $this->handlers->get($docType);
        $doc = $h->find($docId, true);

        if (! $this->permissions->can($user, $h->feature(), 'post', $doc)) {
            $out['note'] = 'Anda tidak punya hak posting untuk dokumen ini; pratinjau tetap ditampilkan sebagai gambaran.';
        }
        if ($h->status($doc) !== 'draft') {
            $out['error'] = 'Pratinjau hanya untuk dokumen berstatus Draft.';

            return $out;
        }

        $out['approval'] = $this->approvals->requirementFor($docType, $doc, $user, ApprovalRule::AKSI_POST) !== null;

        $tanggal = $h->tanggal($doc);
        $this->periods->assertPostable($tanggal);
        $h->validate($doc, $user);

        $out['nomor'] = $this->numbering->next($docType, $tanggal);
        $taxInput = $h->taxInput($doc);
        $taxes = $taxInput === null ? null : $this->taxes->calculate($taxInput);
        $stock = $this->stock->apply($docType, $docId, $tanggal, $h->stockMovements($doc));

        $drafts = $this->engine->build($docType, $h->ruleContext($doc, $taxes, $stock), $tanggal, $docId, (int) $user->getKey(), $h->journalMemo($doc));

        foreach ($drafts as $draft) {
            $j = $this->journals->post($draft); // 8 validasi jurnal tetap berlaku
            $out['journals'][] = $this->present($j);
        }
        if ($out['journals'] === []) {
            $out['note'] = trim(($out['note'] ?? '') . ' Dokumen ini tidak menghasilkan jurnal.');
        }
        $out['ok'] = true;

        return $out;
    }

    private function present(Journal $j): array
    {
        $j->loadMissing('lines.account');
        $lines = [];
        $d = '0';
        $k = '0';
        foreach ($j->lines as $l) {
            $lines[] = [
                'akun' => ($l->account?->kode ? $l->account->kode . ' - ' : '') . ($l->account?->nama ?? ('#' . $l->account_id)),
                'debit' => (string) $l->debit, 'kredit' => (string) $l->kredit,
            ];
            $d = Money::add($d, (string) $l->debit);
            $k = Money::add($k, (string) $l->kredit);
        }

        return [
            'nomor' => $j->nomor, 'tanggal' => $j->tanggal?->toDateString(), 'memo' => $j->memo,
            'lines' => $lines, 'total_debit' => $d, 'total_kredit' => $k,
        ];
    }
}
