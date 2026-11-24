<?php

namespace App\Providers;

use App\Services\Accounting\Posting\JournalRuleRegistry;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\CashBank\Posting\BankTransferPostingHandler;
use App\Services\CashBank\Posting\LineDocumentPostingHandler;
use App\Models\CashBank\CashPayment;
use App\Models\CashBank\CashReceipt;
use App\Models\CashBank\Expense;
use Illuminate\Support\ServiceProvider;

/**
 * Modul Kas & Bank. Mendaftarkan handler posting dan aturan jurnalnya ke inti akuntansi (ALG-02/ALG-04):
 * menambah dokumen = menambah konfigurasi, bukan mengubah mesin.
 */
class CashBankServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $handlers = $this->app->make(PostingHandlerRegistry::class);
        $rules = $this->app->make(JournalRuleRegistry::class);

        $all = [
            new LineDocumentPostingHandler('cash_receipt', 'penerimaan', CashReceipt::class, 'in', 'rekening_tujuan_id'),
            new LineDocumentPostingHandler('cash_payment', 'pembayaran', CashPayment::class, 'out', 'rekening_sumber_id'),
            new LineDocumentPostingHandler('expense', 'pencatatan_beban', Expense::class, 'out', 'rekening_pembayaran_id'),
            new BankTransferPostingHandler(),
        ];

        foreach ($all as $handler) {
            $handlers->register($handler);
            $rules->register(...$handler->journalRules());
        }

        $this->loadRoutesFrom(base_path('routes/cashbank.php'));
        $this->loadRoutesFrom(base_path('routes/cashbank_reconciliation.php'));
    }
}
