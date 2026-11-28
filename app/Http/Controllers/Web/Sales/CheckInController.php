<?php

namespace App\Http\Controllers\Web\Sales;

use App\Http\Controllers\Controller;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\CheckIn\CheckInService;
use App\Support\Web\ResolvesAbilities;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Check In kunjungan: daftar + ringkasan per petugas, dan input manual dari panel. Aplikasi Flutter memakai endpoint API yang sama layanannya. */
class CheckInController extends Controller
{
    use ResolvesAbilities;

    public function __construct(private CheckInService $service, private CurrentCompany $current)
    {
    }

    public function index(Request $request): View
    {
        $f = $request->validate([
            'user_id' => ['sometimes', 'nullable', 'integer'], 'contact_id' => ['sometimes', 'nullable', 'integer'],
            'dari' => ['sometimes', 'nullable', 'date'], 'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
        ]);
        $rows = $this->service->list($f);
        $ringkas = $rows->groupBy('user_id')->map(fn ($g) => ['petugas' => $g->first()->petugas, 'jumlah' => $g->count(), 'terakhir' => $g->max('waktu')])->sortByDesc('jumlah')->values();

        $petugas = DB::table('company_users as m')->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.company_id', $this->current->id())->orderBy('u.name')->pluck('u.name', 'u.id')->all();

        return view('pages.check-in.index', [
            'rows' => $rows, 'ringkas' => $ringkas, 'petugas' => $petugas, 'filters' => $f, 'can' => $this->abilities($request, 'check_in'),
            'kontak' => $this->kontak(),
        ]);
    }

    public function create(): View
    {
        return view('pages.check-in.form', ['kontak' => $this->kontak(), 'row' => ['waktu' => now('Asia/Jakarta')->format('Y-m-d\TH:i')]]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate($this->service->rules());
        try {
            $this->service->record($d, $request->user());
        } catch (DomainException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.sales.check-ins.index')->with('success', 'Check-in dicatat.');
    }

    /** @return array<int,string> */
    private function kontak(): array
    {
        return DB::table('contacts')->where('company_id', $this->current->id())->where('is_aktif', true)->orderBy('nama')->limit(500)->pluck('nama', 'id')->all();
    }
}
