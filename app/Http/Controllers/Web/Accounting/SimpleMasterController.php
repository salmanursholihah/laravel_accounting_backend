<?php

namespace App\Http\Controllers\Web\Accounting;

use App\Exceptions\MasterException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Accounting\Masters\SimpleMasterService;
use App\Support\Web\ResolvesAbilities;
use App\Support\Web\SimpleMasterScreens;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** CRUD Web untuk lima master sederhana. Jenis ('res') dibaca dari default rute. Validasi dan aturan bisnis = SimpleMasterService. */
class SimpleMasterController extends Controller
{
    use ResolvesAbilities;

    public function __construct(private SimpleMasterService $service)
    {
    }

    public function index(Request $request): View
    {
        $res = $this->res($request);
        $screen = $this->screen($res);
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:50'], 'is_aktif' => ['sometimes', 'nullable', 'boolean']]);
        $rows = $this->service->list($res, array_filter([
            'q' => $request->input('q'),
            'is_aktif' => $request->filled('is_aktif') ? $request->boolean('is_aktif') : null,
        ], fn ($v) => $v !== null && $v !== ''));

        return view('pages.masters.simple.index', [
            'res' => $res, 'screen' => $screen, 'rows' => $rows,
            'labels' => $this->options($res),
            'filters' => ['q' => $request->input('q'), 'is_aktif' => $request->input('is_aktif')],
            'can' => $this->abilities($request, $screen['fitur']),
        ]);
    }

    public function create(Request $request): View
    {
        $res = $this->res($request);

        return view('pages.masters.simple.form', ['res' => $res, 'screen' => $this->screen($res), 'row' => ['is_aktif' => true, 'level_harga_default' => 1], 'isEdit' => false, 'opts' => $this->options($res)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $res = $this->res($request);
        $screen = $this->screen($res);
        $data = $request->validate($this->service->rules($res, true));

        try {
            $this->service->create($res, $data, $request->user());
        } catch (MasterException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.masters.{$res}.index")->with('success', $screen['title'] . ' disimpan.');
    }

    public function edit(Request $request): View
    {
        $res = $this->res($request);
        $id = $this->id($request);

        return view('pages.masters.simple.form', [
            'res' => $res, 'screen' => $this->screen($res), 'row' => $this->service->find($res, $id)->attributesToArray(),
            'id' => $id, 'isEdit' => true, 'opts' => $this->options($res),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $res = $this->res($request);
        $id = $this->id($request);
        $screen = $this->screen($res);
        $this->service->find($res, $id); // 404 bila bukan milik perusahaan aktif
        $data = $request->validate($this->service->rules($res, false));

        try {
            $this->service->update($res, $id, $data, $request->user());
        } catch (MasterException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route("web.masters.{$res}.index")->with('success', $screen['title'] . ' diperbarui.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $res = $this->res($request);
        $this->screen($res);

        try {
            $this->service->delete($res, $this->id($request), $request->user());
        } catch (MasterException $e) {
            return redirect()->route("web.masters.{$res}.index")->with('error', $e->getMessage());
        }

        return redirect()->route("web.masters.{$res}.index")->with('success', 'Data dihapus.');
    }

    private function res(Request $request): string
    {
        return (string) $request->route('res');
    }

    private function id(Request $request): int
    {
        return (int) $request->route('id');
    }

    private function screen(string $res): array
    {
        return SimpleMasterScreens::get($res) ?? abort(404);
    }

    /** @return array<string, array<int|string,string>> Pilihan isian bertipe select, sekaligus dipakai sebagai label di daftar. */
    private function options(string $res): array
    {
        return match ($res) {
            'shipping-methods' => ['akun' => Account::query()->where('is_header', false)->where('is_aktif', true)->whereIn('tipe', ['expense', 'other_expense', 'cogs'])->orderBy('kode')->get()
                ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all()],
            'fob-terms' => ['pj' => ['penjual' => 'Penjual', 'pembeli' => 'Pembeli']],
            default => [],
        };
    }
}
