<?php

namespace App\Http\Requests\Web\Settings;

use App\Services\Sales\Masters\PrintTemplateService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Simpan Desain Cetakan dari formulir Web. Isian datar (header_teks, kolom[i][key|label|lebar], footer_teks, tanda_tangan[i])
 * dirakit menjadi layout_json, lalu divalidasi dengan aturan PrintTemplateService (sama dengan API).
 */
class PrintTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $kolom = collect((array) $this->input('kolom', []))
            ->map(fn ($r) => [
                'key' => trim((string) ($r['key'] ?? '')), 'label' => trim((string) ($r['label'] ?? '')),
                'lebar' => ($r['lebar'] ?? '') === '' || ($r['lebar'] ?? null) === null ? null : $r['lebar'],
            ])
            ->filter(fn ($r) => $r['key'] !== '' || $r['label'] !== '')
            ->values()->all();
        $ttd = collect((array) $this->input('tanda_tangan', []))->map(fn ($t) => trim((string) $t))->filter()->values()->all();

        $this->merge(['layout_json' => [
            'header' => ['teks' => $this->input('header_teks'), 'tampil_logo' => $this->boolean('tampil_logo'), 'tampil_alamat' => $this->boolean('tampil_alamat')],
            'kolom' => $kolom,
            'footer' => ['teks' => $this->input('footer_teks'), 'tanda_tangan' => $ttd],
        ]]);
    }

    public function rules(): array
    {
        return app(PrintTemplateService::class)->rules();
    }

    public function attributes(): array
    {
        return ['doc_type' => 'jenis dokumen', 'ukuran_kertas' => 'ukuran kertas', 'layout_json.kolom.*.key' => 'kunci kolom', 'layout_json.kolom.*.label' => 'judul kolom', 'layout_json.kolom.*.lebar' => 'lebar kolom'];
    }
}
