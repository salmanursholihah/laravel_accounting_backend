<?php

namespace App\Support\Web;

use App\Models\BankTransfer;
use App\Models\CashPayment;
use App\Models\CashReceipt;
use App\Models\Expense;
use App\Models\SupplierTransfer;
use App\Services\CashBank\Documents\BankTransferService;
use App\Services\CashBank\Documents\CashPaymentService;
use App\Services\CashBank\Documents\CashReceiptService;
use App\Services\CashBank\Documents\ExpenseService;
use App\Services\CashBank\Documents\SupplierTransferService;

/**
 * Peta dokumen Kas & Bank yang dilayani satu controller Web. Kunci = jenis dokumen (sama dengan docType posting).
 * Menambah dokumen header-baris baru cukup menambah satu entri di sini, satu blok route, dan satu baris menu di Navigation.
 */
final class CashDocScreens
{
    /** @return array<string, array<string, mixed>> */
    public static function all(): array
    {
        return [
            'cash_receipt' => [
                'prefix' => 'kas-bank/penerimaan', 'fitur' => 'penerimaan', 'judul' => 'Penerimaan', 'lines' => true,
                'service' => CashReceiptService::class, 'model' => CashReceipt::class, 'tax' => ['ppn', 'ppnbm'],
                'bank_label' => 'Setor ke rekening', 'bank_col' => 'rekening_tujuan_id', 'akun_label' => 'Akun lawan (pendapatan/lainnya)',
            ],
            'cash_payment' => [
                'prefix' => 'kas-bank/pembayaran', 'fitur' => 'pembayaran', 'judul' => 'Pembayaran', 'lines' => true,
                'service' => CashPaymentService::class, 'model' => CashPayment::class, 'tax' => ['ppn'],
                'bank_label' => 'Bayar dari rekening', 'bank_col' => 'rekening_sumber_id', 'akun_label' => 'Akun lawan (biaya/lainnya)',
            ],
            'expense' => [
                'prefix' => 'buku-besar/beban', 'fitur' => 'pencatatan_beban', 'judul' => 'Pencatatan Beban', 'lines' => true,
                'service' => ExpenseService::class, 'model' => Expense::class, 'tax' => ['ppn'],
                'bank_label' => 'Dibayar dari rekening', 'bank_col' => 'rekening_pembayaran_id', 'akun_label' => 'Akun beban',
            ],
            'bank_transfer' => [
                'prefix' => 'kas-bank/transfer', 'fitur' => 'transfer_bank', 'judul' => 'Transfer Bank', 'lines' => false,
                'service' => BankTransferService::class, 'model' => BankTransfer::class, 'tax' => [],
                'bank_label' => null, 'bank_col' => null, 'akun_label' => null,
            ],
            'supplier_transfer' => [
                'prefix' => 'kas-bank/transfer-pemasok', 'fitur' => 'transfer_pemasok', 'judul' => 'Transfer Pemasok', 'lines' => false,
                'service' => SupplierTransferService::class, 'model' => SupplierTransfer::class, 'tax' => [],
                'bank_label' => null, 'bank_col' => null, 'akun_label' => null,
            ],
        ];
    }

    public static function get(string $doc): array
    {
        return self::all()[$doc] ?? abort(404);
    }
}
