<?php

namespace App\Http\Controllers\Web\Crud;

use App\Http\Controllers\Controller;
use App\Services\Platform\Audit\AuditLogger;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dasar CRUD Web untuk master sederhana (B17). Tampilan memakai pages.crud.index dan pages.crud.form yang digerakkan
 * oleh daftar kolom dan isian dari kelas turunan. Master tidak dihapus fisik: DELETE = nonaktifkan (konvensi B9), dicatat di audit.
 *
 * Spesifikasi isian ($fields): [name, label, type: text|number|email|date|select, options: kunci di options(), required, step, min, max, maxlength, hint].
 * Spesifikasi kolom ($columns): [key, label, type: text|money|rate|opt, options: kunci di options(), class].
 */
abstract class CrudWebController extends Controller
{
    use ResolvesAbilities;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function fitur(): string;

    /** Nama entitas untuk audit. */
    abstract protected function doc(): string;

    /** Awalan nama rute, mis. web.ledger.budgets. */
    abstract protected function routeBase(): string;

    abstract protected function judul(): string;

    abstract protected function rules(?int $id): array;

    abstract protected function defaults(): array;

    /** @return list<array<string,mixed>> */
    abstract protected function fields(): array;

    /** @return list<array<string,mixed>> */
    abstract protected function columns(): array;

    /** @return array<string, array<int|string,string>> Pilihan isian select, sekaligus label di daftar. */
    protected function options(): array
    {
        return [];
    }

    /** @return list<array<string,mixed>> Isian penyaring tambahan di daftar (sama bentuknya dengan $fields). */
    protected function filterFields(): array
    {
        return [];
    }

    protected function applyFilters(Builder $q, Request $request): void
    {
    }

    protected function orderBy(Builder $q): void
    {
        $q->orderByDesc('id');
    }

    /** @return array<string,string>|null Galat bisnis tambahan (mis. duplikat), kunci = nama isian. */
    protected function check(array $d, ?int $id): ?array
    {
        return null;
    }

    public function __construct(private AuditLogger $audit)
    {
    }

    public function index(Request $request): View
    {
        $request->validate(['aktif' => ['sometimes', 'nullable', 'boolean']] + $this->filterRules());
        $q = ($this->model())::query();
        if ($request->filled('aktif')) {
            $q->where('is_aktif', $request->boolean('aktif'));
        }
        $this->applyFilters($q, $request);
        $this->orderBy($q);

        $names = array_merge(['aktif'], array_column($this->filterFields(), 'name'));

        return view('pages.crud.index', [
            'rows' => $q->limit(300)->get(),
            'columns' => $this->columns(),
            'options' => $this->options(),
            'filterFields' => $this->filterFields(),
            'filters' => $request->only($names),
            'can' => $this->abilities($request, $this->fitur()),
            'routeBase' => $this->routeBase(),
            'judul' => $this->judul(),
        ]);
    }

    public function create(): View
    {
        return view('pages.crud.form', $this->formData($this->defaults(), false, null));
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate($this->rules(null));
        if ($err = $this->check($d, null)) {
            return back()->withInput()->withErrors($err);
        }
        unset($d['is_aktif']);
        $uid = (int) $request->user()->getKey();

        DB::transaction(function () use ($d, $uid) {
            $m = ($this->model())::create($d + ['is_aktif' => true, 'created_by' => $uid, 'updated_by' => $uid]);
            $this->audit->log($this->doc(), (int) $m->getKey(), 'create', null, $d, null, null, $uid);
        });

        return redirect()->route($this->routeBase() . '.index')->with('success', $this->judul() . ' disimpan.');
    }

    public function edit(int $id): View
    {
        $m = ($this->model())::query()->findOrFail($id);
        $row = $m->attributesToArray();
        foreach ($this->fields() as $f) {
            $v = $row[$f['name']] ?? null;
            if (($f['type'] ?? 'text') === 'number' && is_string($v) && str_contains($v, '.')) {
                $row[$f['name']] = rtrim(rtrim($v, '0'), '.');
            }
            if (($f['type'] ?? 'text') === 'date' && $m->{$f['name']}) {
                $row[$f['name']] = $m->{$f['name']}->toDateString();
            }
        }

        return view('pages.crud.form', $this->formData($row, true, $id));
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        ($this->model())::query()->findOrFail($id);
        $d = $request->validate($this->rules($id));
        if ($err = $this->check($d, $id)) {
            return back()->withInput()->withErrors($err);
        }
        $uid = (int) $request->user()->getKey();

        DB::transaction(function () use ($id, $d, $uid) {
            $m = ($this->model())::query()->lockForUpdate()->findOrFail($id);
            $before = $m->only(array_keys($d));
            $m->forceFill($d + ['updated_by' => $uid])->save();
            $this->audit->log($this->doc(), $id, 'update', $before, $d, null, null, $uid);
        });

        return redirect()->route($this->routeBase() . '.index')->with('success', $this->judul() . ' diperbarui.');
    }

    /** DELETE = nonaktifkan. */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $m = ($this->model())::query()->findOrFail($id);
        $uid = (int) $request->user()->getKey();
        $m->forceFill(['is_aktif' => false, 'updated_by' => $uid])->save();
        $this->audit->log($this->doc(), $id, 'deactivate', null, null, null, null, $uid);

        return redirect()->route($this->routeBase() . '.index')->with('success', $this->judul() . ' dinonaktifkan.');
    }

    /** @return array<string,mixed> */
    private function filterRules(): array
    {
        $r = [];
        foreach ($this->filterFields() as $f) {
            $r[$f['name']] = ['sometimes', 'nullable', 'string', 'max:150'];
        }

        return $r;
    }

    /** @return array<string,mixed> */
    private function formData(array $row, bool $isEdit, ?int $id): array
    {
        return [
            'row' => $row, 'isEdit' => $isEdit, 'id' => $id, 'fields' => $this->fields(), 'options' => $this->options(),
            'routeBase' => $this->routeBase(), 'judul' => $this->judul(),
        ];
    }
}
