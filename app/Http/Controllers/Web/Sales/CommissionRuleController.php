<?php

namespace App\Http\Controllers\Web\Sales;

use App\Models\CommissionRule;

/** Komisi Penjual (aturan komisi), halaman Web. Perhitungan komisi tetap di CommissionService. */
class CommissionRuleController extends B9MasterWebController
{
    protected function model(): string { return CommissionRule::class; }

    protected function fitur(): string { return 'komisi_penjual'; }

    protected function doc(): string { return 'commission_rule'; }

    protected function routeBase(): string { return 'web.sales.commission-rules'; }

    protected function viewBase(): string { return 'pages.sales.commission-rules'; }

    protected function judul(): string { return 'Aturan komisi'; }

    protected function defaults(): array { return ['dasar' => 'dpp', 'saat' => 'posted', 'is_aktif' => true]; }

    protected function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'salesperson_id' => ['nullable', 'integer'],
            'dasar' => ['required', 'in:dpp,subtotal,total'],
            'saat' => ['required', 'in:posted,lunas'],
            'persen' => ['required', 'numeric', 'between:0,100'],
            'berlaku_dari' => ['nullable', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];
    }
}
