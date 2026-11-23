<?php

namespace App\Modules\Sales\Orders;

use App\Modules\Accounting\PaymentTerms\PaymentTerm;
use App\Modules\Accounting\Support\Money;
use App\Modules\Sales\Models\Customer;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Quotations\SalesQuotationService;
use App\Modules\Sales\SalesException;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/**
 * Pesanan Penjualan (UC-30). Baris barang punya qty_sisa (belum dikirim); baris jasa/akun tidak dikirim lewat Pengiriman.
 * Status partial/closed otomatis dari qty_dikirim (Pengiriman) atau tutup manual. Tanpa stok dan tanpa jurnal.
 */
class SalesOrderService extends AbstractSalesOrderService
{
    public const DOC = 'sales_order';

    public function doc(): string
    {
        return self::DOC;
    }

    protected function headerClass(): string
    {
        return SalesOrder::class;
    }

    protected function lineClass(): string
    {
        return SalesOrderLine::class;
    }

    protected function fk(): string
    {
        return 'sales_order_id';
    }

    protected function label(): string
    {
        return 'Pesanan penjualan';
    }

    protected function tracksRemaining(): bool
    {
        return true;
    }

    protected function extraRules(): array
    {
        return ['tanggal_kirim_diminta' => ['nullable', 'date'], 'payment_term_id' => ['nullable', 'integer'], 'salesperson_id' => ['nullable', 'integer']];
    }

    protected function extraHeader(array $data, string $tanggal, Customer $cust): array
    {
        $kirim = ! empty($data['tanggal_kirim_diminta']) ? Carbon::parse($data['tanggal_kirim_diminta'])->toDateString() : null;
        if ($kirim !== null && $kirim < $tanggal) {
            throw new SalesException('Tanggal kirim diminta tidak boleh lebih awal dari tanggal pesanan.', 'date_requested');
        }
        $termId = $data['payment_term_id'] ?? $cust->payment_term_id;
        if ($termId !== null) {
            PaymentTerm::query()->where('is_aktif', true)->find($termId) ?? throw SalesException::notFound('Syarat pembayaran');
        }

        return ['tanggal_kirim_diminta' => $kirim, 'payment_term_id' => $termId, 'salesperson_id' => $data['salesperson_id'] ?? $cust->salesperson_id ?? null];
    }

    /** Pesanan hasil salinan Penawaran: Penawaran ditutup dan ditautkan. */
    protected function afterOpen(Model $doc): void
    {
        if ($doc->source_type !== SalesQuotationService::DOC || ! $doc->source_id) {
            return;
        }
        $q = SalesQuotation::query()->lockForUpdate()->find($doc->source_id);
        if ($q && $q->status === 'open') {
            $q->forceFill(['status' => 'closed'])->save();
            $this->links->link(SalesQuotationService::DOC, (int) $q->getKey(), self::DOC, (int) $doc->getKey(), null, (string) $doc->total);
        }
    }

    protected function afterCancel(Model $doc): void
    {
        if ($doc->source_type !== SalesQuotationService::DOC || ! $doc->source_id) {
            return;
        }
        $q = SalesQuotation::query()->lockForUpdate()->find($doc->source_id);
        if ($q && $q->status === 'closed') {
            $q->forceFill(['status' => 'open'])->save();
        }
    }

    /** Dipakai Pengiriman: status dari qty baris barang. Panggil dengan baris Pesanan sudah dikunci. */
    public static function refreshStatus(SalesOrder $so): void
    {
        $lines = SalesOrderLine::query()->where('sales_order_id', $so->getKey())->whereNotNull('item_id')->get()
            ->filter(fn ($l) => Money::cmp((string) $l->qty_dikirim, '0') > 0 || Money::cmp((string) $l->qty_sisa, '0') > 0);
        $kirim = $lines->contains(fn ($l) => Money::cmp((string) $l->qty_dikirim, '0') > 0);
        $sisa = $lines->contains(fn ($l) => Money::cmp((string) $l->qty_sisa, '0') > 0);
        $status = ! $kirim ? 'open' : ($sisa ? 'partial' : 'closed');
        if ($so->status !== $status && in_array($so->status, ['open', 'partial', 'closed'], true)) {
            $so->forceFill(['status' => $status])->save();
        }
    }
}
