<?php

namespace App\Http\Controllers\Web\Reports;

use App\Http\Controllers\Controller;
use App\Services\Accounting\Reports\AgingReportService;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Umur Piutang (hak umur_piutang) dan Umur Utang (hak umur_utang). Rumus bucket dan sisa tagihan ada di AgingReportService (ALG-10). */
class AgingReportController extends Controller
{
    public function receivables(Request $request, AgingReportService $svc, CurrentCompany $current): View
    {
        return $this->run($request, $svc, $current, 'piutang');
    }

    public function payables(Request $request, AgingReportService $svc, CurrentCompany $current): View
    {
        return $this->run($request, $svc, $current, 'utang');
    }

    private function run(Request $request, AgingReportService $svc, CurrentCompany $current, string $sisi): View
    {
        $f = $request->validate([
            'per_tanggal' => ['sometimes', 'nullable', 'date'],
            'mode' => ['sometimes', 'nullable', 'in:ringkas,rinci'],
            'kontak_kode' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);
        $f['per_tanggal'] = $f['per_tanggal'] ?? now()->toDateString();
        $f['mode'] = $f['mode'] ?? 'ringkas';
        $f['kontak_kode'] = $f['kontak_kode'] ?? '';

        return view('pages.reports.aging', [
            'sisi' => $sisi,
            'judul' => $sisi === 'piutang' ? 'Umur Piutang' : 'Umur Utang',
            'f' => $f,
            'kontak' => $this->contacts($current->id(), $sisi === 'piutang' ? 'customers' : 'suppliers'),
            'data' => $svc->aging($sisi, $f['per_tanggal'], $f['mode'], $f['kontak_kode'] !== '' ? $f['kontak_kode'] : null),
        ]);
    }

    /** Kode kontak => "kode - nama" untuk pelanggan atau pemasok perusahaan aktif. */
    private function contacts(int $companyId, string $table): array
    {
        return DB::table("{$table} as x")
            ->join('contacts as k', fn ($j) => $j->on('k.id', '=', 'x.contact_id')->on('k.company_id', '=', 'x.company_id'))
            ->where('x.company_id', $companyId)->orderBy('k.nama')
            ->get(['k.kode', 'k.nama'])
            ->mapWithKeys(fn ($r) => [(string) $r->kode => "{$r->kode} - {$r->nama}"])->all();
    }
}
