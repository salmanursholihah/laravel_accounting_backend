<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Services\Ledger\Budgets\BudgetRequestAttachmentService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lampiran RAB: unggah, hapus, dan unduh. Aturan ada di BudgetRequestAttachmentService. */
class BudgetRequestAttachmentController extends Controller
{
    public function __construct(private BudgetRequestAttachmentService $service)
    {
    }

    public function store(Request $request, int $id): RedirectResponse
    {
        $cfg = (array) config('rab.lampiran');
        $request->validate(
            ['berkas' => ['required', 'file', 'max:' . $cfg['maks_kb'], 'mimes:' . implode(',', $cfg['ekstensi'])]],
            [
                'berkas.required' => 'Pilih berkas yang akan dilampirkan.',
                'berkas.max' => "Ukuran berkas maksimal {$cfg['maks_kb']} KB.",
                'berkas.mimes' => 'Jenis berkas tidak diizinkan. Boleh: ' . implode(', ', $cfg['ekstensi']) . '.',
                'berkas.file' => 'Berkas gagal diunggah.',
            ],
        );

        try {
            $f = $this->service->add($id, $request->file('berkas'), $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', "Lampiran {$f->nama} ditambahkan.");
    }

    public function destroy(Request $request, int $id, int $fileId): RedirectResponse
    {
        try {
            $this->service->remove($id, $fileId, $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.budget-requests.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.budget-requests.show', $id)->with('success', 'Lampiran dihapus.');
    }

    public function download(int $id, int $fileId): StreamedResponse
    {
        return $this->service->download($id, $fileId);
    }
}
