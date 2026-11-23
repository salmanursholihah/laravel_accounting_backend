<?php

namespace App\Modules\Purchasing\DownPayments;

use App\Models\User;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Purchasing\Models\PurchaseDownPayment;
use App\Modules\Purchasing\Models\PurchaseOrder;
use App\Modules\Purchasing\Models\Supplier;
use App\Modules\Purchasing\PurchasingException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Uang Muka Pembelian (UC-41). Posting: Dr Uang Muka Pembelian (subledger pemasok) / Cr Kas/Bank.
 * Bila terkait PO: PO harus Open/Partial, pemasok sama, dan total uang muka aktif (selain void) tidak boleh melebihi total PO.
 */
class PurchaseDownPaymentService
{
    public const DOC = 'purchase_down_payment';

    public function __construct(private CurrentCompany $current, private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'contact_id' => ['required', 'integer'],
            'rekening_pembayaran_id' => ['required', 'integer'],
            'purchase_order_id' => ['nullable', 'integer'],
            'nominal' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function find(int $id): PurchaseDownPayment
    {
        return PurchaseDownPayment::query()->find($id) ?? throw PurchasingException::notFound('Uang muka pembelian');
    }

    public function create(array $data, User $user): PurchaseDownPayment
    {
        return DB::transaction(function () use ($data, $user) {
            $header = $this->prepare($data, null);
            $doc = PurchaseDownPayment::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header, null, null, (int) $user->getKey());

            return $doc;
        });
    }

    public function update(int $id, array $data, User $user): PurchaseDownPayment
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = PurchaseDownPayment::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Uang muka pembelian');
            $doc = app(ApprovalService::class)->releaseIfPending($doc, self::DOC);
            if ($doc->status !== 'draft') {
                throw PurchasingException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw PurchasingException::conflict();
            }
            $header = $this->prepare($data, (int) $doc->getKey());
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'update', null, $header, null, null, (int) $user->getKey());

            return $doc;
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = PurchaseDownPayment::query()->lockForUpdate()->find($id) ?? throw PurchasingException::notFound('Uang muka pembelian');
            if ($doc->status !== 'draft') {
                throw PurchasingException::notDraft((string) $doc->status);
            }
            $this->audit->log(self::DOC, $id, 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            $doc->delete();
        });
    }

    /** Dipakai juga saat posting: total uang muka aktif sebuah PO selain dokumen ini tidak boleh melebihi total PO. */
    public static function assertWithinPo(int $poId, string $nominal, ?int $ignoreId): void
    {
        $po = PurchaseOrder::query()->lockForUpdate()->find($poId) ?? throw PurchasingException::notFound('Pesanan pembelian');
        $dipakai = PurchaseDownPayment::query()->where('purchase_order_id', $poId)->where('status', '<>', 'void')
            ->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->sum('nominal');
        if (Money::cmp(Money::add((string) $dipakai, $nominal), (string) $po->total) > 0) {
            throw new PurchasingException("Total uang muka ({$dipakai} + {$nominal}) melebihi total PO {$po->nomor} ({$po->total}).", 'dp_exceeds_po');
        }
    }

    private function prepare(array $d, ?int $selfId): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);
        $cid = $this->current->id();

        $sup = Supplier::query()->where('contact_id', (int) $d['contact_id'])->first() ?? throw new PurchasingException('Pemasok tidak ditemukan.', 'supplier_not_found');
        if (! DB::table('contacts')->where('company_id', $cid)->where('id', $sup->contact_id)->where('is_aktif', true)->exists()) {
            throw new PurchasingException('Pemasok nonaktif tidak bisa dipakai transaksi.', 'supplier_inactive');
        }
        $bank = DB::table('bank_accounts')->where('company_id', $cid)->where('id', (int) $d['rekening_pembayaran_id'])->first();
        if (! $bank) {
            throw new PurchasingException('Rekening kas/bank tidak ditemukan.', 'bank_account_not_found');
        }
        if (! $bank->is_aktif) {
            throw new PurchasingException('Rekening kas/bank nonaktif tidak bisa dipakai transaksi.', 'bank_account_inactive');
        }
        $nominal = Money::round((string) $d['nominal']);
        if (Money::cmp($nominal, '0') <= 0) {
            throw new PurchasingException('Nominal uang muka harus lebih dari 0.', 'nominal_zero');
        }

        $poId = ! empty($d['purchase_order_id']) ? (int) $d['purchase_order_id'] : null;
        if ($poId !== null) {
            $po = PurchaseOrder::query()->find($poId) ?? throw PurchasingException::notFound('Pesanan pembelian');
            if (! in_array($po->status, ['open', 'partial'], true)) {
                throw new PurchasingException("PO {$po->nomor} berstatus {$po->status}; uang muka hanya untuk PO Open atau Partial.", 'po_not_open');
            }
            if ((int) $po->contact_id !== (int) $sup->contact_id) {
                throw new PurchasingException('Pemasok uang muka berbeda dari pemasok PO.', 'po_supplier_mismatch');
            }
            self::assertWithinPo($poId, $nominal, $selfId);
        }

        return [
            'tanggal' => $tanggal, 'contact_id' => (int) $sup->contact_id, 'kode_mata_uang' => $this->current->company()->mata_uang_dasar, 'kurs' => '1',
            'rekening_pembayaran_id' => (int) $bank->id, 'purchase_order_id' => $poId, 'nominal' => $nominal, 'total' => $nominal,
            'sisa_belum_dipakai' => $nominal, 'memo' => $d['memo'] ?? null,
        ];
    }
}
