<?php

namespace App\Http\Controllers\Web\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Settings\PrintTemplateRequest;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Sales\Masters\PrintTemplateService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Desain Cetakan, halaman Web. Aturan ada di PrintTemplateService. Hapus = nonaktifkan, seperti API. */
class PrintTemplateController extends Controller
{
    public function index(Request $request, PrintTemplateService $svc, PermissionChecker $checker): View
    {
        $request->validate(['doc_type' => ['sometimes', 'nullable', 'regex:/^[a-z_]{3,40}$/'], 'aktif' => ['sometimes', 'nullable', 'boolean']]);
        $user = $request->user();

        return view('pages.settings.print-templates.index', [
            'rows' => $svc->list($request->input('doc_type') ?: null, $request->filled('aktif') ? $request->boolean('aktif') : null),
            'docTypes' => $this->docTypes(),
            'filters' => ['doc_type' => $request->input('doc_type'), 'aktif' => $request->input('aktif')],
            'can' => [
                'create' => $checker->can($user, 'desain_cetakan', 'create'),
                'update' => $checker->can($user, 'desain_cetakan', 'update'),
                'delete' => $checker->can($user, 'desain_cetakan', 'delete'),
            ],
        ]);
    }

    public function create(Request $request): View
    {
        return view('pages.settings.print-templates.form', [
            'row' => ['doc_type' => $request->input('doc_type'), 'ukuran_kertas' => 'A4', 'orientasi' => 'portrait', 'is_default' => false, 'is_aktif' => true],
            'layout' => $this->layoutRows([]),
            'isEdit' => false,
        ] + $this->options(null));
    }

    public function store(PrintTemplateRequest $request, PrintTemplateService $svc): RedirectResponse
    {
        try {
            $svc->create($request->safe()->except('is_aktif'), $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.print-templates.index')->with('success', 'Desain disimpan.');
    }

    public function edit(int $id, PrintTemplateService $svc): View
    {
        $m = $svc->find($id);

        return view('pages.settings.print-templates.form', [
            'row' => $m->only(['doc_type', 'nama', 'ukuran_kertas', 'orientasi', 'is_default', 'is_aktif']),
            'layout' => $this->layoutRows($m->layout_json ?? []),
            'isEdit' => true,
            'id' => $id,
        ] + $this->options($m->doc_type));
    }

    public function update(PrintTemplateRequest $request, int $id, PrintTemplateService $svc): RedirectResponse
    {
        $existing = $svc->find($id)->layout_json ?? [];
        $data = $request->validated();
        $data['layout_json'] = $this->mergeLayout($existing, $data['layout_json'] ?? []);

        try {
            $svc->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.print-templates.index')->with('success', 'Desain diperbarui.');
    }

    public function destroy(Request $request, int $id, PrintTemplateService $svc): RedirectResponse
    {
        $svc->find($id);
        $svc->deactivate($id, $request->user());

        return redirect()->route('web.settings.print-templates.index')->with('success', 'Desain dinonaktifkan.');
    }

    /** Jenis dokumen yang punya penomoran = jenis dokumen yang bisa dicetak. @return array<string,string> */
    private function docTypes(): array
    {
        return collect(config('numbering.types', []))->map(fn ($t) => $t['label'])->all();
    }

    /** @return array{docOptions:array, ukuranOptions:array, orientasiOptions:array} Jenis dokumen yang sudah tersimpan tetap muncul walau tidak ada di daftar. */
    private function options(?string $current): array
    {
        $docs = $this->docTypes();
        if ($current && ! isset($docs[$current])) {
            $docs[$current] = $current;
        }

        return ['docOptions' => $docs, 'ukuranOptions' => PrintTemplateService::UKURAN, 'orientasiOptions' => PrintTemplateService::ORIENTASI];
    }

    /** Isian formulir dari layout_json: 12 baris kolom dan 6 tanda tangan. */
    private function layoutRows(array $l): array
    {
        $kolom = array_slice(array_values((array) ($l['kolom'] ?? [])), 0, 12);
        $kolom = array_pad($kolom, 12, ['key' => '', 'label' => '', 'lebar' => null]);
        $ttd = array_pad(array_slice(array_values((array) ($l['footer']['tanda_tangan'] ?? [])), 0, 6), 6, '');

        return [
            'header_teks' => $l['header']['teks'] ?? null, 'tampil_logo' => (bool) ($l['header']['tampil_logo'] ?? false),
            'tampil_alamat' => (bool) ($l['header']['tampil_alamat'] ?? false), 'kolom' => $kolom,
            'footer_teks' => $l['footer']['teks'] ?? null, 'tanda_tangan' => $ttd,
        ];
    }

    /** Kunci layout yang tidak ada di formulir (mis. dari SPA) dipertahankan; yang ada di formulir diganti. */
    private function mergeLayout(array $old, array $new): array
    {
        $out = $old;
        $out['header'] = array_merge((array) ($old['header'] ?? []), (array) ($new['header'] ?? []));
        $out['footer'] = array_merge((array) ($old['footer'] ?? []), (array) ($new['footer'] ?? []));
        $out['kolom'] = $new['kolom'] ?? [];

        return $out;
    }
}
