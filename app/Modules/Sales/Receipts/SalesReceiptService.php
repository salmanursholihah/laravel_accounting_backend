<?php

namespace App\Modules\Sales\Receipts;

use App\Models\User;
use App\Modules\Accounting\Allocation\PaymentAllocator;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReceipt;
use App\Modules\Sales\Models\SalesReceiptAllocation;
use App\Modules\Sales\SalesException;
use Carbon\Carbon;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Draft Penerimaan Penjualan (pelunasan piutang; cermin Pembayaran Pembelian). Mode alokasi ditentukan oleh isi draft:
 *  - 'allocations' diisi  = MANUAL: dicek terhadap faktur terbuka (disimpan sebagai baris alokasi draft);
 *  - 'allocations' kosong = OTOMATIS: dihitung saat Posting, jatuh tempo terlama dulu (ALG-06), karena sisa
 *    tagihan baru pasti setelah faktur dikunci di dalam transaksi posting.
 * Keputusan MVP: nominal harus habis dialokasikan. Kelebihan terima (jadi Uang Muka Penjualan) menunggu modul
 * Uang Muka (kolom sales_down_payment_id di tabel alokasi sengaja tidak dipakai); diskon pelunasan cepat juga belum.
 * Nama field API sama dengan Pembayaran Pembelian ('rekening_id' = rekening yang MENERIMA uang).
 */
class SalesReceiptService
{
    public function __construct(private CurrentCompany $current, private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'contact_id' => ['required', 'integer'],
            'rekening_id' => ['required', 'integer'],
            'nominal' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'allocations' => ['nullable', 'array', 'max:200'],
            'allocations.*.sales_invoice_id' => ['required', 'integer'],
            'allocations.*.nominal' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }

    public function find(int $id): SalesReceipt
    {
        return SalesReceipt::query()->findOrFail($id)->load('allocations');
    }

    public function create(array $data, User $user): SalesReceipt
    {
        [$header, $allocs] = $this->prepare($data);

        return DB::transaction(function () use ($header, $allocs, $user) {
            $doc = SalesReceipt::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeAllocations($doc, $allocs, $user);
            $this->audit->log('sales_receipt', (int) $doc->getKey(), 'create', null, $this->snapshot($doc, $allocs));

            return $doc->load('allocations');
        });
    }

    public function update(int $id, array $data, User $user): SalesReceipt
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = SalesReceipt::query()->lockForUpdate()->findOrFail($id);
            $doc = app(ApprovalService::class)->releaseIfPending($doc, 'sales_receipt'); // 6A.4: ubah dokumen pending = batalkan pengajuan
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw SalesException::conflict();
            }

            [$header, $allocs] = $this->prepare($data);
            $before = $this->snapshot($doc->load('allocations'));
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            SalesReceiptAllocation::query()->where('sales_receipt_id', $doc->getKey())->delete();
            $this->writeAllocations($doc, $allocs, $user);
            $this->audit->log('sales_receipt', (int) $doc->getKey(), 'update', $before, $this->snapshot($doc, $allocs));

            return $doc->load('allocations');
        });
    }

    public function delete(int $id): void
    {
        DB::transaction(function () use ($id) {
            $doc = SalesReceipt::query()->lockForUpdate()->findOrFail($id);
            if ($doc->status !== 'draft') {
                throw SalesException::notDraft((string) $doc->status);
            }
            $this->audit->log('sales_receipt', (int) $doc->getKey(), 'delete', $this->snapshot($doc->load('allocations')), null);
            SalesReceiptAllocation::query()->where('sales_receipt_id', $doc->getKey())->delete();
            $doc->delete();
        });
    }

    /** Faktur pelanggan yang masih terbuka, urut jatuh tempo (layar pola A), plus saran alokasi otomatis bila nominal diberikan. */
    public function openInvoices(int $contactId, ?string $nominal = null, ?string $tanggal = null): array
    {
        $rows = self::openRows($contactId, $tanggal)->map(fn (SalesInvoice $i) => [
            'id' => (int) $i->id, 'nomor' => $i->nomor,
            'tanggal' => $i->tanggal->toDateString(), 'jatuh_tempo' => self::dueDate($i),
            'total' => (string) $i->total, 'sisa' => (string) $i->sisa_tagihan,
        ])->sortBy([['jatuh_tempo', 'asc'], ['tanggal', 'asc'], ['id', 'asc']])->values();

        $out = ['faktur' => $rows->all(), 'total_sisa' => Money::round(Money::sum($rows->pluck('sisa')->all()))];
        if ($nominal !== null) {
            $a = PaymentAllocator::auto($nominal, $rows->all());
            $out['saran_alokasi'] = $a['allocations'];
            $out['belum_teralokasi'] = $a['sisa'];
        }

        return $out;
    }

    /** Faktur terbuka pelanggan; urut id agar urutan penguncian selalu sama (anti-deadlock, ALG-02). */
    public static function openRows(int $contactId, ?string $maxTanggal = null, bool $lock = false): Collection
    {
        $q = SalesInvoice::query()->where('contact_id', $contactId)->where('status', 'posted')->where('sisa_tagihan', '>', 0);
        if ($maxTanggal !== null) {
            $q->where('tanggal', '<=', $maxTanggal);
        }
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->orderBy('id')->get();
    }

    /** Bentuk faktur terbuka untuk PaymentAllocator. */
    public static function allocatorRows(Collection $invoices): array
    {
        return $invoices->map(fn (SalesInvoice $i) => [
            'id' => (int) $i->id, 'sisa' => (string) $i->sisa_tagihan,
            'jatuh_tempo' => self::dueDate($i), 'tanggal' => $i->tanggal->toDateString(),
        ])->all();
    }

    /** jatuh_tempo faktur penjualan boleh NULL di skema: anggap jatuh tempo pada tanggal faktur. */
    private static function dueDate(SalesInvoice $i): string
    {
        return ($i->jatuh_tempo ?? $i->tanggal)->toDateString();
    }

    private function prepare(array $data): array
    {
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);
        $cid = $this->current->id();

        $cust = Customer::query()->where('contact_id', (int) $data['contact_id'])->first()
            ?? throw new SalesException('Pelanggan tidak ditemukan.', 'customer_not_found');
        if (! DB::table('contacts')->where('company_id', $cid)->where('id', $cust->contact_id)->where('is_aktif', true)->exists()) {
            throw new SalesException('Pelanggan nonaktif tidak bisa dipakai transaksi.', 'customer_inactive');
        }

        // rekening dibaca langsung dari tabelnya: modul bisnis tidak saling memanggil (Tahap 8)
        $bank = DB::table('bank_accounts')->where('company_id', $cid)->where('id', (int) $data['rekening_id'])->first();
        if (! $bank) {
            throw new SalesException('Rekening kas/bank tidak ditemukan.', 'bank_account_not_found');
        }
        if (! $bank->is_aktif) {
            throw new SalesException('Rekening kas/bank nonaktif tidak bisa dipakai transaksi.', 'bank_account_inactive');
        }

        $nominal = Money::round((string) $data['nominal']);
        if (Money::cmp($nominal, '0') <= 0) {
            throw new SalesException('Nominal penerimaan harus lebih dari 0.', 'amount_invalid');
        }

        $allocs = [];
        if (! empty($data['allocations'])) {
            $open = self::openRows((int) $cust->contact_id, $tanggal)->keyBy('id')->map(fn ($i) => ['sisa' => (string) $i->sisa_tagihan])->all();
            try {
                $allocs = PaymentAllocator::manual($nominal, array_map(fn ($a) => [
                    'invoice_id' => (int) $a['sales_invoice_id'], 'nominal' => $a['nominal'],
                ], $data['allocations']), $open);
            } catch (DomainException $e) {
                throw new SalesException($e->getMessage(), 'allocation_invalid');
            }
        }

        return [[
            'tanggal' => $tanggal, 'contact_id' => (int) $cust->contact_id, 'rekening_penerimaan_id' => (int) $bank->id,
            'nominal' => $nominal, 'total' => $nominal, 'memo' => $data['memo'] ?? null,
            'kode_mata_uang' => $this->current->company()->mata_uang_dasar, 'kurs' => '1',
        ], $allocs];
    }

    private function writeAllocations(SalesReceipt $doc, array $allocs, User $user): void
    {
        foreach ($allocs as $a) {
            SalesReceiptAllocation::create([
                'sales_receipt_id' => $doc->getKey(), 'sales_invoice_id' => $a['invoice_id'],
                'nominal_dialokasikan' => $a['nominal'], 'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
        }
    }

    private function snapshot(SalesReceipt $d, ?array $allocs = null): array
    {
        return [
            'tanggal' => $d->tanggal?->toDateString(), 'contact_id' => $d->contact_id, 'rekening_id' => $d->rekening_penerimaan_id,
            'nominal' => (string) $d->nominal, 'memo' => $d->memo,
            'alokasi' => $allocs ?? $d->allocations->map(fn ($a) => ['invoice_id' => $a->sales_invoice_id, 'nominal' => (string) $a->nominal_dialokasikan])->all(),
        ];
    }
}
