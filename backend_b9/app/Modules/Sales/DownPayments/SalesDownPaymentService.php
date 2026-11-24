<?php

namespace App\Modules\Sales\DownPayments;

use App\Models\User;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesDownPayment;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\SalesException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Uang Muka Penjualan (UC-32). Jurnal saat Posting: Dr Kas/Bank rekening . Cr Uang Muka Penjualan (subledger pelanggan).
 * Bila terkait Pesanan: Pesanan Open/Partial, pelanggan sama, total uang muka aktif (selain void) <= total Pesanan.
 * PPN atas uang muka belum didukung (tabel tidak punya kolom pajak); pajak dihitung di Faktur.
 */
class SalesDownPaymentService
{
    public const DOC = 'sales_down_payment';

    public function __construct(private CurrentCompany $current, private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'contact_id' => ['required', 'integer'],
            'rekening_penerimaan_id' => ['required', 'integer'],
            'sales_order_id' => ['nullable', 'integer'],
            'nominal' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function find(int $id): SalesDownPayment
    {
        return SalesDownPayment::query()->find($id) ?? throw SalesException::notFound('Uang muka penjualan');
    }

    public function create(array $data, User $user): SalesDownPayment
    {
        return DB::transaction(function () use ($data, $user) {
            $header = $this->prepare($data, null);
            $doc = SalesDownPayment::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header, null, null, (int) $user->getKey());

            return $doc;
        });
    }

    public function update(int $id, array $data, User $user): SalesDownPayment
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = SalesDownPayment::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound('Uang muka penjualan');
            $doc = app(ApprovalService::class)->releaseIfPending($doc, self::DOC);
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw SalesException::conflict();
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
            $doc = SalesDownPayment::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound('Uang muka penjualan');
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            $this->audit->log(self::DOC, $id, 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            $doc->delete();
        });
    }

    /** Dipakai juga saat posting: total uang muka aktif sebuah Pesanan selain dokumen ini tidak boleh melebihi total Pesanan. */
    public static function assertWithinOrder(int $soId, string $nominal, ?int $ignoreId): void
    {
        $so = SalesOrder::query()->lockForUpdate()->find($soId) ?? throw SalesException::notFound('Pesanan penjualan');
        $dipakai = SalesDownPayment::query()->where('sales_order_id', $soId)->where('status', '<>', 'void')
            ->when($ignoreId, fn ($q) => $q->where('id', '<>', $ignoreId))->sum('nominal');
        if (Money::cmp(Money::add((string) $dipakai, $nominal), (string) $so->total) > 0) {
            throw new SalesException("Total uang muka ({$dipakai} + {$nominal}) melebihi total pesanan {$so->nomor} ({$so->total}).", 'dp_exceeds_order');
        }
    }

    private function prepare(array $d, ?int $selfId): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);
        $cid = $this->current->id();

        $cust = Customer::query()->where('contact_id', (int) $d['contact_id'])->first() ?? throw new SalesException('Pelanggan tidak ditemukan.', 'customer_not_found');
        if (! DB::table('contacts')->where('company_id', $cid)->where('id', $cust->contact_id)->where('is_aktif', true)->exists()) {
            throw new SalesException('Pelanggan nonaktif tidak bisa dipakai transaksi.', 'customer_inactive');
        }
        $bank = DB::table('bank_accounts')->where('company_id', $cid)->where('id', (int) $d['rekening_penerimaan_id'])->first();
        if (! $bank) {
            throw new SalesException('Rekening kas/bank tidak ditemukan.', 'bank_account_not_found');
        }
        if (! $bank->is_aktif) {
            throw new SalesException('Rekening kas/bank nonaktif tidak bisa dipakai transaksi.', 'bank_account_inactive');
        }
        $nominal = Money::round((string) $d['nominal']);
        if (Money::cmp($nominal, '0') <= 0) {
            throw new SalesException('Nominal uang muka harus lebih dari 0.', 'nominal_zero');
        }

        $soId = ! empty($d['sales_order_id']) ? (int) $d['sales_order_id'] : null;
        if ($soId !== null) {
            $so = SalesOrder::query()->find($soId) ?? throw SalesException::notFound('Pesanan penjualan');
            if (! in_array($so->status, ['open', 'partial'], true)) {
                throw new SalesException("Pesanan {$so->nomor} berstatus {$so->status}; uang muka hanya untuk Pesanan Open atau Partial.", 'so_not_open');
            }
            if ((int) $so->contact_id !== (int) $cust->contact_id) {
                throw new SalesException('Pelanggan uang muka berbeda dari pelanggan pesanan.', 'so_customer_mismatch');
            }
            self::assertWithinOrder($soId, $nominal, $selfId);
        }

        return [
            'tanggal' => $tanggal, 'contact_id' => (int) $cust->contact_id, 'kode_mata_uang' => $this->current->company()->mata_uang_dasar, 'kurs' => '1',
            'rekening_penerimaan_id' => (int) $bank->id, 'sales_order_id' => $soId, 'nominal' => $nominal, 'total' => $nominal,
            'sisa_belum_dipakai' => $nominal, 'memo' => $d['memo'] ?? null,
        ];
    }
}
