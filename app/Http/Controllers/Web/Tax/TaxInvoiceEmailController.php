<?php

namespace App\Http\Controllers\Web\Tax;

use App\Http\Controllers\Controller;
use App\Models\SalesInvoice;
use App\Models\TaxInvoiceEmail;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Tax\TaxInvoiceEmailService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Email Faktur Pajak: kirim ringkasan faktur penjualan posted ber-PPN ke email pelanggan, dengan riwayat pengiriman. */
class TaxInvoiceEmailController extends Controller
{
    use ResolvesAbilities;

    public function __construct(private TaxInvoiceEmailService $service, private CurrentCompany $current)
    {
    }

    public function index(Request $request): View
    {
        $rows = TaxInvoiceEmail::query()->orderByDesc('id')->limit(200)->get();
        $nomor = SalesInvoice::query()->whereIn('id', $rows->pluck('sales_invoice_id'))->pluck('nomor', 'id')->all();

        return view('pages.tax-invoice-emails.index', ['rows' => $rows, 'nomor' => $nomor, 'can' => $this->abilities($request, 'email_faktur_pajak')]);
    }

    public function create(Request $request): View
    {
        $faktur = SalesInvoice::query()->where('status', 'posted')->where('total_pajak', '>', 0)->orderByDesc('tanggal')->orderByDesc('id')->limit(200)->get();
        $kontak = DB::table('contacts')->where('company_id', $this->current->id())->whereIn('id', $faktur->pluck('contact_id')->filter())->get()->keyBy('id');
        $options = $faktur->mapWithKeys(fn (SalesInvoice $f) => [
            $f->id => "{$f->nomor} · {$f->tanggal->format('d/m/Y')} · " . ($kontak[$f->contact_id]->nama ?? 'Tanpa pelanggan') . ' · PPN Rp ' . number_format((float) $f->total_pajak, 2, ',', '.'),
        ])->all();

        return view('pages.tax-invoice-emails.form', ['options' => $options, 'row' => ['tanggal' => now()->toDateString(), 'sales_invoice_id' => $request->query('faktur')]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'sales_invoice_id' => ['required', 'integer'],
            'email_tujuan' => ['nullable', 'email', 'max:190'],
            'tanggal' => ['required', 'date'],
            'pesan' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $rec = $this->service->send((int) $d['sales_invoice_id'], $d['email_tujuan'] ?? null, $d['pesan'] ?? null, $d['tanggal'], $request->user());
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        $back = redirect()->route('web.tax.invoice-emails.index');

        return $rec->status === 'terkirim'
            ? $back->with('success', 'Email faktur pajak dikirim ke ' . $rec->email_tujuan . '.')
            : $back->with('error', 'Email gagal dikirim: ' . $rec->galat);
    }
}
