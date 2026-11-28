<?php

namespace App\Http\Controllers\Web\Sales;

use App\Models\SalesTarget;
use App\Services\Sales\Commission\CommissionService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Target Penjualan, halaman Web. Daftar menampilkan capaian dari CommissionService::achievement (sama dengan API). */
class SalesTargetController extends B9MasterWebController
{
    protected function model(): string { return SalesTarget::class; }

    protected function fitur(): string { return 'target_penjualan'; }

    protected function doc(): string { return 'sales_target'; }

    protected function routeBase(): string { return 'web.sales.sales-targets'; }

    protected function viewBase(): string { return 'pages.sales.sales-targets'; }

    protected function judul(): string { return 'Target penjualan'; }

    protected function defaults(): array { return ['dasar' => 'dpp', 'is_aktif' => true]; }

    protected function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'periode_awal' => ['required', 'date'],
            'periode_akhir' => ['required', 'date', 'after_or_equal:periode_awal'],
            'salesperson_id' => ['nullable', 'integer'],
            'dasar' => ['required', 'in:dpp,subtotal,total'],
            'nilai_target' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function index(Request $request): View
    {
        $view = parent::index($request);
        $svc = app(CommissionService::class);
        $capaian = [];
        foreach ($view->getData()['rows'] as $t) {
            $capaian[$t->id] = $svc->achievement($t);
        }

        return $view->with('capaian', $capaian);
    }
}
