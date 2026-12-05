<?php

namespace App\Http\Controllers\Web\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Accounting\NumberingRequest;
use App\Services\Accounting\Numbering\NumberingService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Penomoran dokumen (UC-07), halaman Web. Konfigurasi dan pencegahan nomor ganda ada di NumberingService (sama dengan API). */
class NumberingController extends Controller
{
    public const RESET = ['none' => 'Tidak pernah', 'yearly' => 'Tiap tahun', 'monthly' => 'Tiap bulan'];

    public function index(Request $request, CurrentCompany $current, NumberingService $numbering, PermissionChecker $checker): View
    {
        $numbering->seedDefaults();

        return view('pages.accounting.numbering.index', [
            'rows' => $this->rows($current, $numbering),
            'resetLabels' => self::RESET,
            'canUpdate' => $checker->can($request->user(), 'penomoran', 'update'),
        ]);
    }

    public function edit(string $docType, CurrentCompany $current, NumberingService $numbering): View
    {
        $numbering->seedDefaults();
        $row = collect($this->rows($current, $numbering))->firstWhere('doc_type', $docType) ?? abort(404);

        return view('pages.accounting.numbering.form', ['row' => $row, 'resetOptions' => self::RESET]);
    }

    public function update(NumberingRequest $request, string $docType, NumberingService $numbering): RedirectResponse
    {
        abort_unless(array_key_exists($docType, config('numbering.types')), 404);
        $d = $request->validated();

        if ($error = NumberingService::formatError($d['format'], $d['reset'])) {
            return back()->withInput()->withErrors(['format' => $error]);
        }

        $numbering->configure($docType, $d['prefix'], $d['format'], $d['reset']);

        return redirect()->route('web.accounting.numbering.index')->with('success', 'Penomoran diperbarui.');
    }

    /** @return list<array{doc_type:string,label:string,prefix:string,format:string,reset:string,contoh_berikut:string}> */
    private function rows(CurrentCompany $current, NumberingService $numbering): array
    {
        $rows = DB::table('number_sequences')->where('company_id', $current->id())->where('period_key', '-')->get()->keyBy('doc_type');
        $out = [];
        foreach (config('numbering.types') as $docType => $meta) {
            $r = $rows[$docType] ?? null;
            $out[] = [
                'doc_type' => $docType, 'label' => $meta['label'],
                'prefix' => $r->prefix ?? $meta['prefix'],
                'format' => $r->format ?? \App\Services\Platform\Templates\TemplateRepository::cfg('numbering.default_format'),
                'reset' => $r->reset ?? \App\Services\Platform\Templates\TemplateRepository::cfg('numbering.default_reset'),
                'contoh_berikut' => $numbering->preview($docType),
            ];
        }

        return $out;
    }
}
