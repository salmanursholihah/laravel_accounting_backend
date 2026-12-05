<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\CatalogAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 7: katalog Toko Aplikasi. Hanya metadata katalog dan jumlah pemasang. */
class AppCatalogController extends SaController
{
    public function index(CatalogAdminService $s): View
    {
        $apps = DB::table('marketplace_apps')->orderBy('urutan')->orderBy('id')->get();

        return view('superadmin.catalog.index', ['apps' => $apps, 'pasang' => $apps->mapWithKeys(fn ($a) => [$a->kode => $s->installers($a->cek)])]);
    }

    public function update(Request $r, string $kode, CatalogAdminService $s): RedirectResponse
    {
        $d = $r->validate([
            'nama' => ['required', 'string', 'max:120'], 'deskripsi' => ['nullable', 'string', 'max:500'],
            'harga' => ['nullable', 'numeric', 'min:0', 'max:999999999999'], 'status' => ['required', 'in:tersedia,segera'],
            'urutan' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $d['is_active'] = $r->boolean('is_active');

        return $this->act(fn () => $s->update($r->user(), $kode, $d, $this->reason($r)), 'Katalog diperbarui.');
    }
}
