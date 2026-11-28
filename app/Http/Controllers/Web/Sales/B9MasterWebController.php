<?php

namespace App\Http\Controllers\Web\Sales;

use App\Http\Controllers\Controller;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Dasar CRUD Web untuk master B9 (Komisi Penjual, Target Penjualan). Aturan validasi sama dengan Api\Sales\B9MasterController.
 * Master B9 tidak dihapus fisik: tombol "Nonaktifkan" = DELETE yang hanya mematikan is_aktif (konvensi Tahap 5), dan dicatat di audit.
 */
abstract class B9MasterWebController extends Controller
{
    use ResolvesAbilities;

    /** @return class-string<Model> */
    abstract protected function model(): string;

    abstract protected function fitur(): string;

    /** Nama entitas untuk audit (sama dengan API). */
    abstract protected function doc(): string;

    /** Awalan nama rute, mis. web.sales.commission-rules. */
    abstract protected function routeBase(): string;

    /** Awalan view, mis. pages.sales.commission-rules. */
    abstract protected function viewBase(): string;

    abstract protected function judul(): string;

    abstract protected function rules(): array;

    abstract protected function defaults(): array;

    public function __construct(private AuditLogger $audit, private CurrentCompany $current)
    {
    }

    public function index(Request $request): View
    {
        $request->validate(['aktif' => ['sometimes', 'nullable', 'boolean']]);
        $rows = ($this->model())::query()
            ->when($request->filled('aktif'), fn ($q) => $q->where('is_aktif', $request->boolean('aktif')))
            ->orderByDesc('id')->limit(200)->get();

        return view($this->viewBase() . '.index', [
            'rows' => $rows,
            'penjual' => $this->salespeople(true),
            'filters' => ['aktif' => $request->input('aktif')],
            'can' => $this->abilities($request, $this->fitur()),
            'routeBase' => $this->routeBase(),
            'judul' => $this->judul(),
        ]);
    }

    public function create(): View
    {
        return view($this->viewBase() . '.form', ['row' => $this->defaults(), 'isEdit' => false, 'penjual' => $this->salespeople(false), 'routeBase' => $this->routeBase(), 'judul' => $this->judul()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $request->validate($this->rules());
        if ($err = $this->salespersonError($d)) {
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
        // Tanggal diambil dari atribut (bukan serialisasi ISO UTC) supaya tidak bergeser sehari di zona waktu Indonesia.
        foreach (['berlaku_dari', 'berlaku_sampai', 'periode_awal', 'periode_akhir'] as $k) {
            if ($m->{$k}) {
                $row[$k] = $m->{$k}->toDateString();
            }
        }

        return view($this->viewBase() . '.form', ['row' => $row, 'id' => $id, 'isEdit' => true, 'penjual' => $this->salespeople(false, $m->salesperson_id), 'routeBase' => $this->routeBase(), 'judul' => $this->judul()]);
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        ($this->model())::query()->findOrFail($id);
        $d = $request->validate($this->rules());
        if ($err = $this->salespersonError($d)) {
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

    /** DELETE = nonaktifkan (tidak ada hapus fisik). */
    public function destroy(Request $request, int $id): RedirectResponse
    {
        $m = ($this->model())::query()->findOrFail($id);
        $uid = (int) $request->user()->getKey();
        $m->forceFill(['is_aktif' => false, 'updated_by' => $uid])->save();
        $this->audit->log($this->doc(), $id, 'deactivate', null, null, null, null, $uid);

        return redirect()->route($this->routeBase() . '.index')->with('success', $this->judul() . ' dinonaktifkan.');
    }

    /** @return array<string,string>|null Pesan galat bila kontak penjual tidak ada di perusahaan aktif. */
    private function salespersonError(array $d): ?array
    {
        if (empty($d['salesperson_id'])) {
            return null;
        }
        $ada = DB::table('contacts')->where('company_id', $this->current->id())->where('id', (int) $d['salesperson_id'])->exists();

        return $ada ? null : ['salesperson_id' => 'Kontak penjual tidak ditemukan.'];
    }

    /** @return array<int,string> Kontak aktif sebagai pilihan penjual (semua kontak bila $semua, untuk menampilkan nama di daftar). */
    private function salespeople(bool $semua, ?int $keep = null): array
    {
        return DB::table('contacts')
            ->where('company_id', $this->current->id())
            ->when(! $semua, fn ($q) => $q->where(fn ($w) => $w->where('is_aktif', true)->when($keep, fn ($x) => $x->orWhere('id', $keep))))
            ->orderBy('nama')->get()
            ->mapWithKeys(fn ($c) => [(int) $c->id => "{$c->kode} - {$c->nama}"])->all();
    }
}
