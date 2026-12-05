<?php

namespace App\Http\Controllers\Web\Sales;

use App\Http\Controllers\Controller;
use App\Services\Integration\Ecommerce\EcommerceStoreService;
use App\Services\Platform\Plans\QuotaService;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** SmartLink e-Commerce (toko online sendiri): kelola koneksi + kunci API, lihat pesanan masuk, dan impor pesanan dari CSV. */
class EcommerceController extends Controller
{
    use ResolvesAbilities;

    public function __construct(private EcommerceStoreService $service, private CurrentCompany $current)
    {
    }

    public function index(Request $request): View
    {
        $cid = $this->current->id();
        $conns = DB::table('ecommerce_connections as e')->leftJoin('contacts as k', 'k.id', '=', 'e.contact_id')
            ->where('e.company_id', $cid)->where('e.platform', EcommerceStoreService::PLATFORM)->orderBy('e.id')
            ->get(['e.id', 'e.nama', 'e.toko_id', 'e.status', 'e.token_hint', 'e.created_at', 'k.nama as pelanggan']);
        $orders = DB::table('ecommerce_orders as o')->join('ecommerce_connections as e', 'e.id', '=', 'o.ecommerce_connection_id')
            ->leftJoin('sales_orders as s', 's.id', '=', 'o.sales_order_id')
            ->where('o.company_id', $cid)->orderByDesc('o.id')->limit(100)
            ->get(['o.id', 'o.platform_order_id', 'o.status', 'o.total', 'o.created_at', 'e.nama as toko', 'e.toko_id', 's.nomor as nomor_so']);

        return view('pages.ecommerce.index', [
            'conns' => $conns, 'orders' => $orders, 'can' => $this->abilities($request, 'smartlink_e_commerce'),
            'apiUrl' => url('/api/v1/store/orders'), 'newKey' => session('api_key'),
        ]);
    }

    public function create(): View
    {
        return view('pages.ecommerce.form', ['customers' => $this->customers()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'toko_id' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'contact_id' => ['required', 'integer'],
        ]);
        try {
            $r = $this->service->createConnection($d, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.ecommerce.index')->with('success', 'Koneksi toko dibuat. Salin kunci API sekarang; kunci tidak ditampilkan lagi.')->with('api_key', $r['api_key']);
    }

    public function rotate(Request $request, int $id): RedirectResponse
    {
        try {
            $key = $this->service->rotateKey($id, $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('web.sales.ecommerce.index')->with('success', 'Kunci API baru diterbitkan. Kunci lama tidak berlaku lagi.')->with('api_key', $key);
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        try {
            $c = $this->service->connection($id);
            $this->service->setStatus($id, $c->status !== 'aktif', $request->user());
        } catch (DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('web.sales.ecommerce.index')->with('success', 'Status koneksi diperbarui.');
    }

    public function importForm(): View
    {
        $conns = DB::table('ecommerce_connections')->where('company_id', $this->current->id())->where('platform', EcommerceStoreService::PLATFORM)->where('status', 'aktif')
            ->orderBy('nama')->pluck('nama', 'id')->all();

        return view('pages.ecommerce.import', ['conns' => $conns, 'hasil' => session('hasil')]);
    }

    public function import(Request $request): RedirectResponse
    {
        $d = $request->validate(['connection_id' => ['required', 'integer'], 'berkas' => ['required', 'file', 'max:2048', 'mimes:csv,txt']]);
        try {
            // SA-11: batas ukuran berkas paket (QuotaException turunan DomainException, ditangkap di bawah)
            app(QuotaService::class)->assertFileSize($this->current->id(), (int) $request->file('berkas')->getSize());
            $conn = $this->service->connection((int) $d['connection_id']);
            if ($conn->status !== 'aktif') {
                throw new DomainException('Koneksi toko nonaktif.');
            }
            $hasil = $this->service->importCsv($conn, $request->file('berkas')->getRealPath(), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.ecommerce.import')->with('hasil', $hasil)
            ->with('success', "Impor selesai: {$hasil['dibuat']} pesanan dibuat, {$hasil['sudah_ada']} sudah ada, " . count($hasil['galat']) . ' galat.');
    }

    /** @return array<int,string> */
    private function customers(): array
    {
        return DB::table('customers as c')->join('contacts as k', 'k.id', '=', 'c.contact_id')
            ->where('k.company_id', $this->current->id())->where('k.is_aktif', true)->orderBy('k.nama')->pluck('k.nama', 'k.id')->all();
    }
}
