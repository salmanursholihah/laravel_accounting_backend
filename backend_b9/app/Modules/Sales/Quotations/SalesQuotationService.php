<?php

namespace App\Modules\Sales\Quotations;

use App\Models\User;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Models\SalesQuotationLine;
use App\Modules\Sales\Orders\AbstractSalesOrderService;
use App\Modules\Sales\Orders\SalesOrderService;
use App\Modules\Sales\SalesException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Penawaran Penjualan (UC-29). Open -> closed otomatis saat Pesanan hasil salinannya di-Open; kembali Open bila Pesanan itu dibatalkan.
 * Tanpa stok dan tanpa jurnal.
 */
class SalesQuotationService extends AbstractSalesOrderService
{
    public const DOC = 'sales_quotation';

    public function doc(): string
    {
        return self::DOC;
    }

    protected function headerClass(): string
    {
        return SalesQuotation::class;
    }

    protected function lineClass(): string
    {
        return SalesQuotationLine::class;
    }

    protected function fk(): string
    {
        return 'sales_quotation_id';
    }

    protected function label(): string
    {
        return 'Penawaran penjualan';
    }

    protected function extraRules(): array
    {
        return ['berlaku_sampai' => ['nullable', 'date']];
    }

    protected function extraHeader(array $data, string $tanggal, Customer $cust): array
    {
        $sampai = ! empty($data['berlaku_sampai']) ? Carbon::parse($data['berlaku_sampai'])->toDateString() : null;
        if ($sampai !== null && $sampai < $tanggal) {
            throw new SalesException('Berlaku sampai tidak boleh lebih awal dari tanggal penawaran.', 'date_valid_until');
        }

        return ['berlaku_sampai' => $sampai];
    }

    /** Salin penawaran Open menjadi Pesanan draft (sumber tercatat; penawaran ditutup saat Pesanan di-Open). */
    public function toOrder(int $id, User $user): SalesOrder
    {
        return DB::transaction(function () use ($id, $user) {
            $q = SalesQuotation::query()->lockForUpdate()->find($id) ?? throw SalesException::notFound($this->label());
            if ($q->status !== 'open') {
                throw new SalesException("Penawaran berstatus {$q->status}; hanya Open yang bisa dijadikan pesanan.", 'quotation_not_open');
            }
            if ($q->berlaku_sampai && $q->berlaku_sampai->toDateString() < Carbon::today()->toDateString()) {
                throw new SalesException('Penawaran sudah melewati batas berlaku.', 'quotation_expired');
            }
            $lines = SalesQuotationLine::query()->where('sales_quotation_id', $id)->orderBy('line_no')->get()
                ->map(fn ($l) => $l->only(['item_id', 'account_id', 'deskripsi', 'qty', 'unit_id', 'harga', 'diskon_persen', 'tax_code_id', 'warehouse_id']))->all();

            /** @var SalesOrder $so */
            $so = app(SalesOrderService::class)->create([
                'tanggal' => Carbon::today()->toDateString(), 'contact_id' => $q->contact_id, 'diskon' => (string) $q->diskon,
                'memo' => $q->memo, 'lines' => $lines,
            ], $user);
            $so->forceFill(['source_type' => self::DOC, 'source_id' => $q->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'to_order', null, ['sales_order_id' => $so->getKey()], null, null, (int) $user->getKey());

            return $so;
        });
    }
}
