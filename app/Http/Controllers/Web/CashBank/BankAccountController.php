<?php

namespace App\Http\Controllers\Web\CashBank;

use App\Exceptions\AccountException;
use App\Exceptions\CashBankException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\CashBank\BankAccountRequest;
use App\Models\Account;
use App\Models\BankAccount;
use App\Services\CashBank\BankAccounts\BankAccountService;
use App\Services\CashBank\History\BankHistoryService;
use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Rekening Kas/Bank, halaman Web. Hak memakai fitur 'akun_perkiraan' (sama dengan API). Saldo dibaca dari jurnal lewat
 * BankHistoryService; satu rekening = satu akun Kas/Bank (asset, sub tipe cash_bank, bukan induk).
 */
class BankAccountController extends Controller
{
    public function index(Request $request, BankHistoryService $history, PermissionChecker $checker): View
    {
        $request->validate(['as_of' => ['sometimes', 'nullable', 'date']]);
        $data = $history->balances($request->input('as_of') ?: null);
        $user = $request->user();

        return view('pages.cashbank.accounts.index', [
            'data' => $data,
            'asOf' => $request->input('as_of') ?: $data['as_of'],
            'can' => [
                'create' => $checker->can($user, 'akun_perkiraan', 'create'),
                'update' => $checker->can($user, 'akun_perkiraan', 'update'),
                'delete' => $checker->can($user, 'akun_perkiraan', 'delete'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('pages.cashbank.accounts.form', ['bank' => new BankAccount(['is_kas' => false, 'is_aktif' => true]), 'isEdit' => false] + $this->options());
    }

    public function store(BankAccountRequest $request, BankAccountService $svc): RedirectResponse
    {
        try {
            $svc->create($request->createData(), $request->user());
        } catch (CashBankException|AccountException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.cashbank.accounts.index')->with('success', 'Rekening disimpan.');
    }

    public function edit(int $id): View
    {
        return view('pages.cashbank.accounts.form', ['bank' => BankAccount::query()->with('account')->findOrFail($id), 'isEdit' => true] + $this->options());
    }

    public function update(BankAccountRequest $request, int $id, BankAccountService $svc): RedirectResponse
    {
        $bank = BankAccount::query()->findOrFail($id);

        try {
            $svc->update($bank, $request->safe()->only(['nama_bank', 'no_rekening', 'atas_nama', 'is_kas', 'is_aktif']), $request->user());
        } catch (CashBankException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.cashbank.accounts.index')->with('success', 'Rekening diperbarui.');
    }

    public function destroy(int $id, BankAccountService $svc): RedirectResponse
    {
        $bank = BankAccount::query()->findOrFail($id);

        try {
            $svc->delete($bank);
        } catch (CashBankException $e) {
            return redirect()->route('web.cashbank.accounts.index')->with('error', $e->getMessage());
        }

        return redirect()->route('web.cashbank.accounts.index')->with('success', 'Rekening dihapus.');
    }

    /** @return array{freeAccounts:array<int,string>, parentOptions:array<int,string>} Akun Kas/Bank yang belum jadi rekening, dan induk untuk akun baru. */
    private function options(): array
    {
        $taken = BankAccount::query()->pluck('account_id')->all();
        $label = fn ($rows) => $rows->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all();

        return [
            'freeAccounts' => $label(Account::query()->where('tipe', 'asset')->where('sub_tipe', 'cash_bank')->where('is_header', false)->where('is_aktif', true)
                ->whereNotIn('id', $taken)->orderBy('kode')->get()),
            'parentOptions' => $label(Account::query()->where('tipe', 'asset')->where('is_header', true)->orderBy('kode')->get()),
        ];
    }
}
