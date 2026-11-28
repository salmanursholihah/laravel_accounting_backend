<?php

namespace App\Http\Controllers\Web\CashBank;

use App\Http\Controllers\Controller;
use App\Services\Integration\PaymentSyncService;
use App\Services\Integration\VirtualAccountService;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** SmartLink Virtual Account: tagihan VA dan QRIS Midtrans per Faktur Penjualan. Konfigurasi kunci Midtrans ada di halaman e-Payment. */
class VirtualAccountController extends Controller
{
    use ResolvesAbilities;

    public function __construct(private VirtualAccountService $service, private CurrentCompany $current)
    {
    }

    public function index(Request $request): View
    {
        $f = $request->validate([
            'channel' => ['sometimes', 'nullable', Rule::in(array_keys(VirtualAccountService::CHANNELS))],
            'status' => ['sometimes', 'nullable', Rule::in(array_keys(EPaymentController::STATUS))],
        ]);

        $rows = DB::table('payment_gateway_transactions as t')
            ->leftJoin('sales_invoices as i', fn ($j) => $j->on('i.id', '=', 't.sales_invoice_id')->on('i.company_id', '=', 't.company_id'))
            ->leftJoin('contacts as k', 'k.id', '=', 'i.contact_id')
            ->where('t.company_id', $this->current->id())->where('t.provider', 'midtrans')->whereIn('t.channel', ['va', 'qris'])
            ->when($f['channel'] ?? null, fn ($q, $v) => $q->where('t.channel', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('t.status', $v))
            ->orderByDesc('t.id')->limit(100)
            ->get(['t.id', 't.order_id', 't.nominal', 't.status', 't.channel', 't.bank', 't.va_number', 't.kadaluarsa_pada', 't.error', 't.sales_receipt_id', 't.created_at', 'i.nomor as faktur', 'k.nama as pelanggan']);

        return view('pages.cashbank.virtual-account.index', [
            'rows' => $rows, 'statusLabels' => EPaymentController::STATUS, 'channels' => VirtualAccountService::CHANNELS, 'banks' => VirtualAccountService::BANKS,
            'filters' => $f, 'can' => $this->abilities($request, 'smartlink_virtual_account'),
            'canSync' => app(\App\Services\Platform\Access\PermissionChecker::class)->can($request->user(), 'penerimaan_penjualan', 'create'),
        ]);
    }

    public function create(Request $request): View
    {
        $inv = DB::table('sales_invoices as i')->leftJoin('contacts as k', 'k.id', '=', 'i.contact_id')
            ->where('i.company_id', $this->current->id())->where('i.status', 'posted')->where('i.sisa_tagihan', '>', 0)
            ->orderByDesc('i.tanggal')->orderByDesc('i.id')->limit(200)->get(['i.id', 'i.nomor', 'i.tanggal', 'i.sisa_tagihan', 'k.nama']);
        $options = $inv->mapWithKeys(fn ($r) => [$r->id => "{$r->nomor} · " . ($r->nama ?? 'Tanpa pelanggan') . ' · sisa Rp ' . number_format((float) $r->sisa_tagihan, 0, ',', '.')])->all();

        return view('pages.cashbank.virtual-account.form', [
            'invoices' => $options, 'channels' => VirtualAccountService::CHANNELS, 'banks' => VirtualAccountService::BANKS,
            'row' => ['sales_invoice_id' => $request->query('faktur'), 'channel' => 'va', 'bank' => 'bca'],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'sales_invoice_id' => ['required', 'integer'],
            'channel' => ['required', Rule::in(array_keys(VirtualAccountService::CHANNELS))],
            'bank' => ['nullable', 'required_if:channel,va', Rule::in(array_keys(VirtualAccountService::BANKS))],
        ]);

        try {
            $t = $this->service->create((int) $d['sales_invoice_id'], $d['channel'], $d['bank'] ?? null, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.cashbank.va.show', $t->id)->with('success', 'Tagihan dibuat.');
    }

    public function show(int $id): View
    {
        $t = DB::table('payment_gateway_transactions as t')
            ->leftJoin('sales_invoices as i', fn ($j) => $j->on('i.id', '=', 't.sales_invoice_id')->on('i.company_id', '=', 't.company_id'))
            ->where('t.company_id', $this->current->id())->where('t.id', $id)->whereIn('t.channel', ['va', 'qris'])
            ->first(['t.*', 'i.nomor as faktur']);
        abort_if(! $t, 404);

        return view('pages.cashbank.virtual-account.show', ['t' => $t, 'banks' => VirtualAccountService::BANKS, 'statusLabels' => EPaymentController::STATUS]);
    }

    public function sync(int $id, PaymentSyncService $sync): RedirectResponse
    {
        try {
            $body = $sync->sync($id);
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Sinkron selesai: ' . ($body['message'] ?? 'ok') . '.');
    }
}
