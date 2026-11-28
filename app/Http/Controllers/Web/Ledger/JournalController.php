<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use App\Models\JournalLine;
use App\Services\Accounting\Ledger\GeneralJournalService;
use App\Services\Platform\Access\PermissionChecker;
use App\Support\Web\LookupOptions;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Jurnal Umum di panel Web (UC-17). Jurnal umum langsung berstatus Posted (tabel journals hanya berisi jurnal terposting),
 * jadi tidak ada Draft: simpan = posting. Void = jurnal pembalik. Jurnal otomatis dokumen tidak bisa di-void dari sini.
 */
class JournalController extends Controller
{
    private const AMOUNT = ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'];

    private const ATTR = [
        'tanggal' => 'tanggal', 'lines' => 'baris', 'lines.*.account_id' => 'akun baris', 'lines.*.debit' => 'debit baris',
        'lines.*.kredit' => 'kredit baris', 'lines.*.memo' => 'memo baris', 'lines.*.contact_id' => 'kontak baris',
    ];

    public function index(Request $request): View
    {
        $f = $request->validate([
            'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'tipe' => ['sometimes', 'nullable', 'in:general,correction,auto,reversal'],
            'q' => ['sometimes', 'nullable', 'string', 'max:50'],
        ]);

        $q = Journal::query()->withReversalInfo()->orderByDesc('journals.id');
        if (! empty($f['dari'])) {
            $q->where('journals.tanggal', '>=', $f['dari']);
        }
        if (! empty($f['sampai'])) {
            $q->where('journals.tanggal', '<=', $f['sampai']);
        }
        if (! empty($f['tipe'])) {
            $q->where('journals.tipe', $f['tipe']);
        }
        if (! empty($f['q'])) {
            $q->where('journals.nomor', 'like', str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%');
        }

        return view('pages.ledger.journals.index', [
            'rows' => $q->paginate(25)->withQueryString(), 'filter' => $f,
            'canCreate' => app(PermissionChecker::class)->can($request->user(), 'jurnal_umum', 'post'),
        ]);
    }

    public function create(LookupOptions $lookup): View
    {
        return view('pages.ledger.journals.form', ['accounts' => $lookup->postableAccounts(), 'contacts' => $lookup->contacts()]);
    }

    public function store(Request $request, GeneralJournalService $svc): RedirectResponse
    {
        $lines = collect($request->input('lines', []))
            ->filter(fn ($l) => is_array($l) && (filled($l['account_id'] ?? null) || filled($l['debit'] ?? null) || filled($l['kredit'] ?? null)))
            ->values()->all();
        $request->merge(['lines' => $lines]);

        $data = $request->validate([
            'tanggal' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:2', 'max:500'],
            'lines.*.account_id' => ['required', 'integer'],
            'lines.*.debit' => self::AMOUNT,
            'lines.*.kredit' => self::AMOUNT,
            'lines.*.memo' => ['nullable', 'string', 'max:500'],
            'lines.*.contact_id' => ['nullable', 'integer'],
        ], [], self::ATTR);
        $data['tanggal'] = $request->date('tanggal')->toDateString();

        try {
            $j = $svc->createGeneral($data, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.journals.show', $j->id)->with('success', "Jurnal {$j->nomor} diposting.");
    }

    public function show(Request $request, int $id, LookupOptions $lookup): View
    {
        $j = Journal::query()->withReversalInfo()->where('journals.id', $id)->firstOrFail();
        $lines = JournalLine::query()
            ->join('accounts as a', fn ($q) => $q->on('a.id', '=', 'journal_lines.account_id')->on('a.company_id', '=', 'journal_lines.company_id'))
            ->where('journal_lines.journal_id', $j->id)->orderBy('journal_lines.line_no')
            ->get(['journal_lines.line_no', 'a.kode', 'a.nama', 'journal_lines.debit', 'journal_lines.kredit', 'journal_lines.memo', 'journal_lines.contact_id']);
        $asal = $j->reversed_of_id ? Journal::query()->whereKey($j->reversed_of_id)->value('nomor') : null;

        return view('pages.ledger.journals.show', [
            'j' => $j, 'lines' => $lines, 'asal' => $asal, 'contacts' => $lookup->contacts(false),
            'canVoid' => in_array($j->tipe, ['general', 'correction'], true) && ! $j->dibalik_oleh_id
                && app(PermissionChecker::class)->can($request->user(), 'jurnal_umum', 'void'),
        ]);
    }

    public function void(Request $request, int $id, GeneralJournalService $svc): RedirectResponse
    {
        $data = $request->validate(['alasan' => ['required', 'string', 'max:400']], [], ['alasan' => 'alasan pembatalan']);

        try {
            $rev = $svc->void($id, $data['alasan'], $request->user());
        } catch (DomainException $e) {
            return redirect()->route('web.ledger.journals.show', $id)->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.journals.show', $id)->with('success', "Jurnal dibatalkan. Jurnal pembalik: {$rev->nomor}.");
    }
}
