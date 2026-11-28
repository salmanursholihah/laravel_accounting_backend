<?php

namespace App\Http\Controllers\Web\CashBank;

use App\Http\Controllers\Controller;
use App\Models\ApprovalRule;
use App\Services\Accounting\Approval\ApprovalService;
use App\Services\Accounting\Posting\PostingHandlerRegistry;
use App\Services\Accounting\Posting\PostingOrchestrator;
use App\Services\Platform\Access\PermissionChecker;
use App\Support\Web\CashDocScreens;
use App\Support\Web\LookupOptions;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Dokumen Kas & Bank di panel Web: Penerimaan, Pembayaran, Pencatatan Beban, Transfer Bank.
 * Jenis dokumen datang dari default route ('doc'). Aturan bisnis tetap di service Documents/* dan orkestrator posting;
 * controller ini hanya merangkai formulir, hak akses, dan pesan galat. Hapus/ubah hanya untuk Draft.
 */
class CashDocumentController extends Controller
{
    private const ATTR = [
        'lines' => 'baris', 'lines.*.account_id' => 'akun baris', 'lines.*.nominal' => 'nominal baris',
        'lines.*.deskripsi' => 'deskripsi baris', 'lines.*.tax_code_id' => 'kode pajak baris',
        'rekening_id' => 'rekening', 'rekening_asal_id' => 'rekening asal', 'rekening_tujuan_id' => 'rekening tujuan',
        'contact_id' => 'kontak', 'nominal' => 'nominal', 'biaya_admin' => 'biaya admin', 'tanggal' => 'tanggal',
        'no_faktur_pajak' => 'nomor faktur pajak',
        'bank_account_id' => 'rekening bank', 'rekening_tujuan_pemasok' => 'rekening tujuan pemasok',
    ];

    public function index(Request $request, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);
        $f = $request->validate([
            'status' => ['sometimes', 'nullable', 'in:draft,pending_approval,posted,void'],
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'q' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $q = ($s['model'])::query()->orderByDesc('id');
        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }
        if (! empty($f['dari'])) {
            $q->where('tanggal', '>=', $f['dari']);
        }
        if (! empty($f['sampai'])) {
            $q->where('tanggal', '<=', $f['sampai']);
        }
        if (! empty($f['q'])) {
            $q->where('nomor', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%');
        }

        return view('pages.cashbank.documents.index', [
            'doc' => $doc, 's' => $s, 'rows' => $q->paginate(25)->withQueryString(), 'filter' => $f,
            'banks' => $lookup->bankAccounts(false), 'contacts' => $lookup->contacts(false),
            'canCreate' => $checker->can($request->user(), $s['fitur'], 'create'),
        ]);
    }

    public function create(Request $request, LookupOptions $lookup): View
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);
        $blank = new ($s['model'])(['tanggal' => now()->toDateString(), 'jenis_pembayaran' => 'kas_bank', 'dapat_dikreditkan' => true]);

        return $this->form($doc, $s, $blank, false, $lookup);
    }

    public function store(Request $request): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);
        $data = $this->input($request, $doc, $s);

        try {
            $d = app($s['service'])->create($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.docs.{$doc}.show", $d->getKey())->with('success', "{$s['judul']} disimpan sebagai Draft.");
    }

    public function show(Request $request, int $id, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);
        $d = app($s['service'])->find($id);
        $u = $request->user();
        $draft = $d->status === 'draft';

        return view('pages.cashbank.documents.show', [
            'doc' => $doc, 's' => $s, 'd' => $d,
            'banks' => $lookup->bankAccounts(false), 'contacts' => $lookup->contacts(false), 'accounts' => $lookup->postableAccounts(),
            'can' => [
                'update' => $draft && $checker->can($u, $s['fitur'], 'update', $d),
                'delete' => $draft && $checker->can($u, $s['fitur'], 'delete', $d),
                'post' => $draft && $checker->can($u, $s['fitur'], 'post', $d),
                'void' => $d->status === 'posted' && $checker->can($u, $s['fitur'], 'void', $d),
            ],
        ]);
    }

    public function edit(Request $request, int $id, LookupOptions $lookup): View|RedirectResponse
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);
        $d = app($s['service'])->find($id);
        if ($d->status !== 'draft') {
            return redirect()->route("web.docs.{$doc}.show", $id)->with('error', 'Hanya dokumen Draft yang bisa diubah.');
        }

        return $this->form($doc, $s, $d, true, $lookup);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);
        $data = $this->input($request, $doc, $s);

        try {
            app($s['service'])->update($id, $data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.docs.{$doc}.show", $id)->with('success', "{$s['judul']} diperbarui.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $doc = $this->doc($request);
        $s = CashDocScreens::get($doc);

        try {
            app($s['service'])->delete($id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.docs.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.docs.{$doc}.index")->with('success', 'Draft dihapus.');
    }

    /** Posting memakai jalur yang sama dengan API: bila aturan approval berlaku, dokumen diajukan, bukan diposting. */
    public function post(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        CashDocScreens::get($doc);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'draft' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_POST)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_POST);

                return redirect()->route("web.docs.{$doc}.show", $id)->with('success', 'Diajukan, menunggu persetujuan.');
            }
            $r = $orchestrator->post($doc, $id, $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.docs.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.docs.{$doc}.show", $id)->with('success', "Diposting dengan nomor {$r->nomor}.");
    }

    public function void(Request $request, int $id, PostingOrchestrator $orchestrator, ApprovalService $approvals, PostingHandlerRegistry $handlers): RedirectResponse
    {
        $doc = $this->doc($request);
        CashDocScreens::get($doc);
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);
        $h = $handlers->get($doc);
        $model = $h->find($id);

        try {
            if ($h->status($model) === 'posted' && $approvals->requirementFor($doc, $model, $request->user(), ApprovalRule::AKSI_VOID)) {
                $approvals->submit($doc, $id, $request->user(), ApprovalRule::AKSI_VOID, $data['alasan']);

                return redirect()->route("web.docs.{$doc}.show", $id)->with('success', 'Pembatalan diajukan, menunggu persetujuan.');
            }
            $orchestrator->void($doc, $id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route("web.docs.{$doc}.show", $id)->with('error', $e->getMessage());
        }

        return redirect()->route("web.docs.{$doc}.show", $id)->with('success', 'Dokumen dibatalkan (Void).');
    }

    /** Jenis dokumen dari default route. Dibaca dari route (bukan parameter method) karena urutan parameter route tidak terjamin. */
    private function doc(Request $request): string
    {
        $doc = (string) $request->route('doc');
        CashDocScreens::get($doc);

        return $doc;
    }

    /** Validasi memakai aturan service yang sama dengan API; baris yang seluruhnya kosong dibuang dulu. */
    private function input(Request $request, string $doc, array $s): array
    {
        if ($s['lines']) {
            $lines = collect($request->input('lines', []))
                ->filter(fn ($l) => is_array($l) && (filled($l['account_id'] ?? null) || filled($l['nominal'] ?? null) || filled($l['deskripsi'] ?? null)))
                ->values()->all();
            $request->merge(['lines' => $lines]);
            if ($doc === 'expense') {
                $request->merge(['dapat_dikreditkan' => $request->boolean('dapat_dikreditkan')]);
            }
        }

        return $request->validate(app($s['service'])->rules(), [], self::ATTR);
    }

    private function form(string $doc, array $s, Model $d, bool $isEdit, LookupOptions $lookup): View
    {
        $rows = [];
        if ($s['lines'] && $isEdit) {
            $rows = $d->lines->map(fn ($l) => [
                'account_id' => $l->account_id, 'deskripsi' => $l->deskripsi,
                'nominal' => rtrim(rtrim((string) $l->nominal, '0'), '.'), 'tax_code_id' => $l->tax_code_id,
            ])->all();
        }

        return view('pages.cashbank.documents.form', [
            'doc' => $doc, 's' => $s, 'd' => $d, 'isEdit' => $isEdit, 'rows' => $rows,
            'banks' => $lookup->bankAccounts(), 'contacts' => $lookup->contacts(), 'accounts' => $lookup->postableAccounts(),
            'taxes' => $s['tax'] ? $lookup->taxCodes($s['tax']) : [],
        ]);
    }
}
