<?php

namespace App\Services\CashBank\Documents;

use App\Exceptions\CashBankException;
use App\Models\Supplier;
use App\Models\SupplierTransfer;
use App\Models\User;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Periods\PeriodService;
use App\Services\Accounting\Support\Money;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Transfer Pemasok: pembayaran langsung ke rekening pemasok lewat transfer bank, tanpa alokasi ke faktur.
 * Jurnal: Dr Utang Usaha (nominal, subledger pemasok) . Dr Beban Admin Bank (biaya) . Cr Bank (nominal + biaya).
 * Dokumen tanpa baris. Rupiah saja (kurs = 1), sama seperti Transfer Bank.
 */
class SupplierTransferService
{
    public function __construct(
        private CurrentCompany $current,
        private AuditLogger $audit,
        private PeriodService $periods,
        private BankAccountService $banks,
    ) {
    }

    public function docType(): string
    {
        return 'supplier_transfer';
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'contact_id' => ['required', 'integer'],
            'bank_account_id' => ['required', 'integer'],
            'rekening_tujuan_pemasok' => ['nullable', 'string', 'max:60'],
            'nominal' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'biaya_admin' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function find(int $id): SupplierTransfer
    {
        return SupplierTransfer::query()->findOrFail($id);
    }

    public function create(array $data, User $user): SupplierTransfer
    {
        $header = $this->prepare($data);

        return DB::transaction(function () use ($header, $user) {
            $doc = SupplierTransfer::create($header + [
                'status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'create', null, $this->snapshot($doc));

            return $doc;
        });
    }

    public function update(int $id, array $data, User $user): SupplierTransfer
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = SupplierTransfer::query()->lockForUpdate()->findOrFail($id);
            $doc = app(ApprovalService::class)->releaseIfPending($doc, $this->docType());
            if ($doc->status !== 'draft') {
                throw CashBankException::notDraft((string) $doc->status);
            }
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw CashBankException::conflict();
            }

            $before = $this->snapshot($doc);
            $doc->forceFill($this->prepare($data) + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'update', $before, $this->snapshot($doc));

            return $doc;
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id) {
            $doc = SupplierTransfer::query()->lockForUpdate()->findOrFail($id);
            if ($doc->status !== 'draft') {
                throw CashBankException::notDraft((string) $doc->status);
            }
            $this->audit->log($this->docType(), (int) $doc->getKey(), 'delete', $this->snapshot($doc), null);
            $doc->delete();
        });
    }

    private function prepare(array $data): array
    {
        $tanggal = Carbon::parse($data['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);

        if (! Supplier::query()->where('contact_id', (int) $data['contact_id'])->exists()) {
            throw new CashBankException('Pemasok tidak ditemukan.', 'supplier_not_found');
        }
        $bank = $this->banks->assertActive((int) $data['bank_account_id']);

        $nominal = Money::round((string) $data['nominal']);
        $biaya = Money::round((string) ($data['biaya_admin'] ?? '0'));
        if (Money::cmp($nominal, '0') <= 0) {
            throw new CashBankException('Nominal transfer harus lebih dari 0.', 'amount_invalid');
        }
        if (Money::cmp($biaya, '0') < 0) {
            throw new CashBankException('Biaya admin tidak boleh negatif.', 'amount_invalid');
        }

        return [
            'tanggal' => $tanggal,
            'contact_id' => (int) $data['contact_id'],
            'bank_account_id' => $bank->getKey(),
            'rekening_tujuan_pemasok' => $data['rekening_tujuan_pemasok'] ?? null,
            'nominal' => $nominal,
            'biaya_admin' => $biaya,
            'memo' => $data['memo'] ?? null,
            'kode_mata_uang' => $this->current->company()->mata_uang_dasar,
            'kurs' => '1',
        ];
    }

    private function snapshot(SupplierTransfer $d): array
    {
        return [
            'tanggal' => $d->tanggal?->toDateString(), 'contact_id' => $d->contact_id, 'bank_account_id' => $d->bank_account_id,
            'rekening_tujuan_pemasok' => $d->rekening_tujuan_pemasok, 'nominal' => (string) $d->nominal,
            'biaya_admin' => (string) $d->biaya_admin, 'memo' => $d->memo,
        ];
    }
}
