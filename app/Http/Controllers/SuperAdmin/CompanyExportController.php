<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Jobs\Platform\RunCompanyExport;
use App\Services\Platform\Export\CompanyExporter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** SA-12: ekspor satu perusahaan ke berkas di server. Sengaja TANPA rute unduh; pemulihan hanya lewat artisan. */
class CompanyExportController extends SaController
{
    public function index(): View
    {
        return view('superadmin.exports.index', [
            'companies' => DB::table('companies')->orderBy('nama')->limit(500)->get(['id', 'nama', 'status']),
            'exports' => DB::table('platform_company_exports as e')->leftJoin('companies as c', 'c.id', '=', 'e.company_id')->orderByDesc('e.id')->limit(30)
                ->get(['e.id', 'e.company_id', 'e.status', 'e.nama_berkas', 'e.ukuran_byte', 'e.jumlah_tabel', 'e.jumlah_baris', 'e.galat', 'e.selesai', 'e.created_at', 'c.nama as perusahaan']),
            'keep' => (int) config('platform_ops.company_export.keep_days', 14),
        ]);
    }

    public function store(Request $r, CompanyExporter $x): RedirectResponse
    {
        $d = $r->validate(['company_id' => ['required', 'integer']]);
        $reason = $this->reason($r);

        return $this->act(function () use ($r, $x, $d, $reason) {
            RunCompanyExport::dispatch($x->request($r->user(), (int) $d['company_id'], $reason));
        }, 'Ekspor diantrekan. Statusnya tampil di riwayat; berkas hanya ada di server.');
    }
}
