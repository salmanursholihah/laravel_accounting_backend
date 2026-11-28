<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\MasterException;
use App\Http\Controllers\Controller;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Preferensi perusahaan, halaman Web form tunggal. Aturan di SettingsService. Lihat = fitur 'preferensi'; simpan = hak khusus 'ubah_preferensi'. */
class PreferencesController extends Controller
{
    use ResolvesAbilities;

    public function edit(Request $request, SettingsService $svc): View
    {
        return view('pages.platform.settings.edit', [
            'row' => $svc->get()->attributesToArray(),
            'locked' => $svc->inventoryMethodLocked(),
            'canSave' => app(\App\Services\Platform\Access\PermissionChecker::class)->can($request->user(), 'khusus', 'ubah_preferensi'),
        ]);
    }

    public function update(Request $request, SettingsService $svc): RedirectResponse
    {
        $data = $request->validate(SettingsService::RULES);

        try {
            $svc->update($data, $request->user());
        } catch (MasterException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.preferences.edit')->with('success', 'Preferensi disimpan.');
    }
}
