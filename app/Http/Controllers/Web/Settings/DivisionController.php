<?php

namespace App\Http\Controllers\Web\Settings;

use App\Http\Controllers\Controller;
use App\Models\Division;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Master Divisi (kode + nama) dan penautan anggota perusahaan ke satu divisi. Dasar RAB Tahunan dan RAB Bulanan.
 * Memakai fitur RBAC `pengguna` (siapa yang boleh mengatur pengguna, boleh mengatur divisinya).
 */
class DivisionController extends Controller
{
    use ResolvesAbilities;

    public const FITUR = 'pengguna';

    public function __construct(private CurrentCompany $current) {}

    public function index(Request $request): View
    {
        $divisi = Division::query()->orderBy('kode')->get();
        $jumlah = DB::table('company_users')->where('company_id', $this->current->id())->where('status', 'active')->whereNotNull('division_id')
            ->selectRaw('division_id, count(*) as n')->groupBy('division_id')->pluck('n', 'division_id')->all();
        $anggota = DB::table('company_users as cu')->join('users as u', 'u.id', '=', 'cu.user_id')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.company_id', $this->current->id())->where('cu.status', 'active')->orderBy('u.name')
            ->get(['cu.user_id', 'u.name', 'r.nama as role', 'cu.division_id']);

        return view('pages.divisions.index', [
            'divisi' => $divisi,
            'jumlah' => $jumlah,
            'anggota' => $anggota,
            'can' => $this->abilities($request, self::FITUR),
            'opsi' => $divisi->where('is_aktif', true)->mapWithKeys(fn(Division $d) => [$d->id => "{$d->kode} - {$d->nama}"])->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $d = $this->validated($request);
        if (Division::query()->where('kode', $d['kode'])->exists()) {
            return back()->withInput()->withErrors(['form' => "Kode {$d['kode']} sudah dipakai divisi lain."]);
        }
        Division::create($d + ['is_aktif' => true, 'created_by' => $request->user()->getKey(), 'updated_by' => $request->user()->getKey()]);

        return redirect()->route('web.settings.divisions.index')->with('success', "Divisi {$d['kode']} ditambahkan.");
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $div = Division::query()->findOrFail($id);
        $d = $this->validated($request);
        if (Division::query()->where('kode', $d['kode'])->where('id', '!=', $id)->exists()) {
            return back()->withInput()->withErrors(['form' => "Kode {$d['kode']} sudah dipakai divisi lain."]);
        }
        if ($pesan = app(\App\Services\Ledger\Budgets\DivisionRenameGuard::class)->blocker($div, (string) $d['nama'])) {
            return back()->withInput()->withErrors(['form' => $pesan]);
        }
        $div->forceFill($d + ['is_aktif' => $request->boolean('is_aktif'), 'updated_by' => $request->user()->getKey()])->save();

        return redirect()->route('web.settings.divisions.index')->with('success', "Divisi {$d['kode']} diperbarui.");
    }

    public function destroy(int $id): RedirectResponse
    {
        $div = Division::query()->findOrFail($id);
        $dipakai = DB::table('company_users')->where('company_id', $this->current->id())->where('division_id', $id)->exists()
            || DB::table('budget_requests')->where('company_id', $this->current->id())->where('division_id', $id)->exists();
        if ($dipakai) {
            return redirect()->route('web.settings.divisions.index')->with('error', 'Divisi yang masih punya anggota atau RAB tidak bisa dihapus. Nonaktifkan saja.');
        }
        $div->delete();

        return redirect()->route('web.settings.divisions.index')->with('success', 'Divisi dihapus.');
    }

    /** Tautkan anggota ke divisi: anggota[user_id] = division_id, atau kosong untuk lintas divisi. */
    public function assign(Request $request): RedirectResponse
    {
        $in = (array) $request->input('anggota', []);
        $aktif = Division::query()->where('is_aktif', true)->pluck('id')->map(fn($v) => (int) $v)->all();

        foreach ($in as $uid => $div) {
            $div = trim((string) $div);
            if ($div !== '' && (! ctype_digit($div) || ! in_array((int) $div, $aktif, true))) {
                return back()->withErrors(['form' => 'Pilih divisi yang aktif.']);
            }
        }
        DB::transaction(function () use ($in) {
            foreach ($in as $uid => $div) {
                $div = trim((string) $div);
                DB::table('company_users')->where('company_id', $this->current->id())->where('user_id', (int) $uid)
                    ->update(['division_id' => $div === '' ? null : (int) $div]);
            }
        });

        return redirect()->route('web.settings.divisions.index')->with('success', 'Divisi anggota disimpan.');
    }

    /** @return array{kode:string,nama:string} */
    private function validated(Request $request): array
    {
        $request->merge(['kode' => strtoupper(trim((string) $request->input('kode')))]);

        return $request->validate([
            'kode' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9._-]+$/'],
            'nama' => ['required', 'string', 'max:100'],
        ], ['kode.regex' => 'Kode hanya boleh huruf, angka, titik, garis bawah, dan strip.', 'kode.required' => 'Kode divisi wajib diisi.', 'nama.required' => 'Nama divisi wajib diisi.']);
    }
}
