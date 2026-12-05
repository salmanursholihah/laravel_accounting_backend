<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\Platform\Templates\TemplateRepository as Repo;
use App\Services\SuperAdmin\TemplateAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 6: template bawaan perusahaan baru (data yang bisa diedit tanpa deploy, fallback ke config). */
class TemplateController extends SaController
{
    private const LABEL = ['coa' => 'Bagan akun per jenis usaha', 'tax_defaults' => 'Kode pajak dan syarat pembayaran bawaan', 'numbering' => 'Penomoran dokumen (format, reset, prefix)'];

    public function index(): View
    {
        $rows = DB::table('platform_templates')->get()->keyBy('kunci');

        return view('superadmin.templates.index', ['keys' => self::LABEL, 'rows' => $rows]);
    }

    public function show(string $kunci): View
    {
        abort_unless(isset(self::LABEL[$kunci]), 404);
        $row = DB::table('platform_templates')->where('kunci', $kunci)->first();

        return view('superadmin.templates.show', [
            'kunci' => $kunci, 'label' => self::LABEL[$kunci], 'row' => $row,
            'json' => json_encode(Repo::editable($kunci), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'revisi' => DB::table('platform_template_revisions')->where('kunci', $kunci)->orderByDesc('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $r, string $kunci, TemplateAdminService $s): RedirectResponse
    {
        abort_unless(isset(self::LABEL[$kunci]), 404);
        $json = (string) $r->validate(['data' => ['required', 'string', 'max:2000000']])['data'];
        $reason = $this->reason($r);

        return $this->act(fn () => $s->save($r->user(), $kunci, $json, $reason), 'Template disimpan. Berlaku untuk perusahaan yang dibuat setelah ini.');
    }

    public function reset(Request $r, string $kunci, TemplateAdminService $s): RedirectResponse
    {
        abort_unless(isset(self::LABEL[$kunci]), 404);

        return $this->act(fn () => $s->reset($r->user(), $kunci, $this->reason($r)), 'Template dikembalikan ke bawaan config.');
    }
}
