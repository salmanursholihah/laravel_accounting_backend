<?php

namespace App\Http\Controllers\Web\Reports;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiAnalysisService;
use App\Services\Ai\AiConfigService;
use App\Services\Platform\Access\PermissionChecker;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Analisa AI: tanya data usaha dengan bahasa biasa. Konfigurasi kunci API hanya untuk yang berhak 'update'. */
class AiAnalysisController extends Controller
{
    public function index(Request $request, AiAnalysisService $ai, AiConfigService $cfg, PermissionChecker $checker): View
    {
        $user = $request->user();
        $config = $cfg->show();

        return view('pages.reports.ai.index', [
            'history' => $ai->history(),
            'config' => $config,
            'aktif' => $config['status'] === 'aktif' && $config['api_key'] !== null,
            'canAsk' => $checker->can($user, 'analisa_ai', 'create'),
            'canConfig' => $checker->can($user, 'analisa_ai', 'update'),
        ]);
    }

    public function ask(Request $request, AiAnalysisService $ai): RedirectResponse
    {
        $d = $request->validate(['pertanyaan' => ['required', 'string', 'min:5', 'max:500']]);
        try {
            $row = $ai->ask($d['pertanyaan'], $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }
        if ($row->status === 'gagal') {
            return redirect()->route('web.reports.ai.index')->with('error', $row->galat);
        }

        return redirect()->route('web.reports.ai.index')->with('success', 'Jawaban dicatat di riwayat.');
    }

    public function saveConfig(Request $request, AiConfigService $cfg): RedirectResponse
    {
        $request->merge(['kirim_nama' => $request->boolean('kirim_nama')]);
        if (! $request->filled('api_key')) {
            $request->request->remove('api_key');
        }
        $d = $request->validate($cfg->rules());
        try {
            $cfg->save($d);
        } catch (DomainException $e) {
            return back()->withInput($request->except('api_key'))->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.reports.ai.index')->with('success', 'Pengaturan Analisa AI disimpan.');
    }
}
