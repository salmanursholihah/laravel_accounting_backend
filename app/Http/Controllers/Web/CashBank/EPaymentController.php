<?php

namespace App\Http\Controllers\Web\CashBank;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CashBank\EPaymentConfigRequest;
use App\Models\BankAccount;
use App\Services\Integration\IntegrationConfigService;
use App\Services\Integration\PaymentSyncService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * SmartLink e-Payment (Midtrans), halaman Web: konfigurasi (hak khusus atur_integrasi), daftar transaksi link pembayaran, dan
 * sinkron manual. Link pembayaran dibuat dari Faktur Penjualan, bukan dari halaman ini.
 */
class EPaymentController extends Controller
{
    public const STATUS = [
        'pending' => 'Menunggu', 'paid' => 'Dibayar', 'expire' => 'Kedaluwarsa', 'cancel' => 'Batal', 'deny' => 'Ditolak', 'perlu_tinjauan' => 'Perlu tinjauan',
    ];

    public function index(Request $request, IntegrationConfigService $cfg, PermissionChecker $checker, CurrentCompany $current): View
    {
        $request->validate(['status' => ['sometimes', 'nullable', 'in:' . implode(',', array_keys(self::STATUS))]]);
        $user = $request->user();
        $canConfig = $checker->can($user, 'khusus', 'atur_integrasi');

        $rows = DB::table('payment_gateway_transactions as t')
            ->leftJoin('sales_invoices as i', fn ($j) => $j->on('i.id', '=', 't.sales_invoice_id')->on('i.company_id', '=', 't.company_id'))
            ->where('t.company_id', $current->id())->where('t.provider', 'midtrans')
            ->when($request->input('status'), fn ($q, $s) => $q->where('t.status', $s))
            ->orderByDesc('t.id')->limit(50)
            ->get(['t.id', 't.order_id', 't.nominal', 't.status', 't.metode', 't.error', 't.payment_url', 't.sales_receipt_id', 't.created_at', 'i.nomor as faktur']);

        return view('pages.cashbank.epayment.index', [
            'config' => $canConfig ? $cfg->show() : null,
            'canConfigure' => $checker->can($user, 'khusus', 'atur_integrasi'),
            'canSync' => $checker->can($user, 'penerimaan_penjualan', 'create'),
            'banks' => $canConfig ? BankAccount::query()->with('account')->where('is_aktif', true)->get()
                ->mapWithKeys(fn (BankAccount $b) => [$b->id => trim(($b->account?->kode . ' - ' . $b->account?->nama) . ($b->nama_bank ? " ({$b->nama_bank})" : ''))])->all() : [],
            'rows' => $rows,
            'statusLabels' => self::STATUS,
            'filterStatus' => $request->input('status'),
            'webhookUrl' => url('/api/v1/webhooks/midtrans'),
        ]);
    }

    public function saveConfig(EPaymentConfigRequest $request, IntegrationConfigService $cfg): RedirectResponse
    {
        try {
            $cfg->save($request->validated());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.cashbank.epayment.index')->with('success', 'Konfigurasi Midtrans disimpan.');
    }

    public function sync(int $id, PaymentSyncService $sync): RedirectResponse
    {
        try {
            $body = $sync->sync($id);
        } catch (DomainException $e) {
            return redirect()->route('web.cashbank.epayment.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.cashbank.epayment.index')->with('success', 'Sinkron selesai: ' . ($body['message'] ?? 'ok') . '.');
    }
}
