<?php

namespace App\Http\Controllers\Web\Ledger;

use App\Exceptions\AccountException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\Ledger\AccountRequest;
use App\Models\Account;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Akun Perkiraan (UC-15), halaman Web. Aturan induk/anak, tipe, akun sistem, dan penghapusan ada di AccountService (sama dengan API).
 * Tanpa filter, daftar tampil sebagai pohon (urut kode, menjorok menurut kedalaman); dengan filter, tampil datar.
 */
class AccountController extends Controller
{
    public function index(Request $request, PermissionChecker $checker, CurrentCompany $current): View
    {
        $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:50'], 'tipe' => ['sometimes', 'nullable', 'in:' . implode(',', array_keys(AccountRequest::TIPE))]]);
        $q = trim((string) $request->input('q'));
        $tipe = $request->input('tipe');

        $all = Account::query()->orderBy('kode')->get();
        $filtered = $q !== '' || $tipe;

        if ($filtered) {
            $rows = $all->filter(fn (Account $a) => ($tipe === null || $tipe === '' || $a->tipe === $tipe)
                && ($q === '' || str_contains(mb_strtolower($a->kode . ' ' . $a->nama), mb_strtolower($q))))
                ->map(fn (Account $a) => ['account' => $a, 'depth' => 0])->values();
        } else {
            $rows = $this->flatten($all);
        }

        $cid = $current->id();
        $used = DB::table('journal_lines')->where('company_id', $cid)->distinct()->pluck('account_id')
            ->merge(DB::table('opening_balances')->where('company_id', $cid)->distinct()->pluck('account_id'))->flip();
        $system = DB::table('system_accounts')->where('company_id', $cid)->pluck('account_id')->flip();
        $parents = $all->pluck('parent_id')->filter()->flip();
        $user = $request->user();

        return view('pages.ledger.accounts.index', [
            'rows' => $rows,
            'used' => $used,
            'system' => $system,
            'parents' => $parents,
            'tipeLabels' => AccountRequest::TIPE,
            'filters' => ['q' => $request->input('q'), 'tipe' => $tipe],
            'filtered' => (bool) $filtered,
            'can' => [
                'create' => $checker->can($user, 'akun_perkiraan', 'create'),
                'update' => $checker->can($user, 'akun_perkiraan', 'update'),
                'delete' => $checker->can($user, 'akun_perkiraan', 'delete'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('pages.ledger.accounts.form', [
            'account' => new Account(['tipe' => 'asset', 'is_header' => false, 'is_aktif' => true]),
            'isEdit' => false,
        ] + $this->options(null));
    }

    public function store(AccountRequest $request, AccountService $accounts): RedirectResponse
    {
        $data = $request->safe()->except(['is_aktif', 'saldo_normal']);
        if ($request->filled('saldo_normal')) {
            $data['saldo_normal'] = $request->input('saldo_normal');
        }

        try {
            $accounts->create($data, $request->user());
        } catch (AccountException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.accounts.index')->with('success', 'Akun disimpan.');
    }

    public function edit(int $id, AccountService $accounts): View
    {
        $account = Account::query()->findOrFail($id);

        return view('pages.ledger.accounts.form', [
            'account' => $account,
            'isEdit' => true,
            'locked' => $accounts->hasTransactions($account) || $accounts->isSystem($account),
        ] + $this->options($id));
    }

    public function update(AccountRequest $request, int $id, AccountService $accounts): RedirectResponse
    {
        $account = Account::query()->findOrFail($id);
        $data = $request->safe()->except(['saldo_normal']);
        $data['saldo_normal'] = $request->filled('saldo_normal') ? $request->input('saldo_normal') : Account::normalBalanceOf((string) $request->input('tipe'));

        try {
            $accounts->update($account, $data, $request->user());
        } catch (AccountException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.ledger.accounts.index')->with('success', 'Akun diperbarui.');
    }

    public function destroy(int $id, AccountService $accounts): RedirectResponse
    {
        $account = Account::query()->findOrFail($id);

        try {
            $accounts->delete($account);
        } catch (AccountException $e) {
            return redirect()->route('web.ledger.accounts.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.ledger.accounts.index')->with('success', 'Akun dihapus.');
    }

    /** Urut pohon: induk lalu anak-anaknya (urut kode), dengan kedalaman untuk indentasi. Akun yatim ditaruh sebagai akar. */
    private function flatten($all)
    {
        $ids = $all->pluck('id')->flip();
        $byParent = $all->groupBy(fn (Account $a) => $a->parent_id && $ids->has($a->parent_id) ? $a->parent_id : 0);
        $out = collect();
        $walk = function ($parentId, $depth) use (&$walk, $byParent, $out) {
            foreach ($byParent[$parentId] ?? [] as $a) {
                $out->push(['account' => $a, 'depth' => $depth]);
                $walk($a->id, $depth + 1);
            }
        };
        $walk(0, 0);

        return $out;
    }

    /** @return array{tipeOptions:array, parents:array, saldoOptions:array} */
    private function options(?int $selfId): array
    {
        $parents = Account::query()->where('is_header', true)->when($selfId, fn ($q) => $q->where('id', '!=', $selfId))->orderBy('kode')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama} (" . (AccountRequest::TIPE[$a->tipe] ?? $a->tipe) . ')'])->all();

        return [
            'tipeOptions' => AccountRequest::TIPE,
            'parentOptions' => $parents,
            'saldoOptions' => ['debit' => 'Debit', 'credit' => 'Kredit'],
        ];
    }
}
