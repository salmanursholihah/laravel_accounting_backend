<?php

namespace App\Http\Controllers\Web\Platform;

use App\Exceptions\AccountException;
use App\Exceptions\MasterException;
use App\Http\Controllers\Controller;
use App\Models\Account;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Accounting\ChartOfAccounts\SystemAccountService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Settings\SettingsService;
use App\Support\Web\ResolvesAbilities;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Preferensi perusahaan, halaman Web. Dua bagian:
 * 1) form pengaturan umum (SettingsService),
 * 2) Akun Default = pemetaan kunci akun sistem -> akun nyata (SystemAccountService, sama dengan API /system-accounts).
 * Lihat = fitur 'preferensi'; simpan = hak khusus 'ubah_preferensi'.
 */
class PreferencesController extends Controller
{
    use ResolvesAbilities;

    public function edit(Request $request, SettingsService $svc, SystemAccountService $system): View
    {
        $checker = app(PermissionChecker::class);

        $accounts = Account::query()
            ->where('is_aktif', true)->where('is_header', false)
            ->orderBy('kode')->get(['id', 'kode', 'nama', 'tipe']);

        $rows = collect($system->all())->map(function (array $r) use ($accounts) {
            $options = [];
            foreach ($accounts as $a) {
                if (in_array($a->tipe, $r['tipe_diizinkan'], true)) {
                    $options[$a->id] = "{$a->kode} - {$a->nama}";
                }
            }
            // Akun terpetakan yang kini nonaktif/induk tetap tampil supaya pilihan saat ini tidak "hilang" diam-diam.
            if ($r['account'] && ! isset($options[$r['account']['id']])) {
                $options = [$r['account']['id'] => "{$r['account']['kode']} - {$r['account']['nama']}"] + $options;
            }

            return $r + ['options' => $options, 'standar' => $this->standardAccount($r['kunci_akun'])];
        })->all();

        return view('pages.platform.settings.edit', [
            'row' => $svc->get()->attributesToArray(),
            'locked' => $svc->inventoryMethodLocked(),
            'canSave' => $checker->can($request->user(), 'khusus', 'ubah_preferensi'),
            'canCreateAccount' => $checker->can($request->user(), 'akun_perkiraan', 'create'),
            'systemRows' => $rows,
        ]);
    }

    public function update(Request $request, SettingsService $svc): RedirectResponse
    {
        $data = $request->validate(SettingsService::RULES);

        try {
            $svc->update($data, $request->user());
        } catch (MasterException $e) {
            return back()->withInput()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.settings.preferences.edit')->with('success', 'Preferensi disimpan.');
    }

    /** Simpan pemetaan akun default. Baris kosong diabaikan; setiap kunci divalidasi AccountService/SystemAccountService. */
    public function updateSystemAccounts(Request $request, SystemAccountService $system): RedirectResponse
    {
        $data = $request->validate(['akun' => ['sometimes', 'array'], 'akun.*' => ['nullable', 'integer']]);

        $current = collect($system->all())->mapWithKeys(fn (array $r) => [$r['kunci_akun'] => $r['account']['id'] ?? null]);
        $userId = (int) $request->user()->getKey();
        $saved = 0;
        $errors = [];

        foreach ($data['akun'] ?? [] as $key => $accountId) {
            if ($accountId === null || ! $current->has($key) || (int) $current->get($key) === (int) $accountId) {
                continue;
            }

            try {
                $system->map((string) $key, (int) $accountId, $userId);
                $saved++;
            } catch (AccountException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $redirect = redirect()->to(route('web.settings.preferences.edit') . '#akun-default');

        if ($errors) {
            $redirect->withErrors(['akun' => implode(' ', $errors)], 'akun');
        }
        if ($saved > 0) {
            $redirect->with('success', "Akun default disimpan ({$saved} perubahan).");
        } elseif (! $errors) {
            $redirect->with('success', 'Tidak ada perubahan akun default.');
        }

        return $redirect;
    }

    /**
     * Buat akun standar (dari config/coa.php) untuk satu kunci yang belum punya akun, lalu petakan.
     * Berguna untuk perusahaan yang dibuat dengan template Dagang/Jasa tetapi memakai fitur Manufaktur:
     * template itu tidak membuat "Barang Dalam Proses" dan "Persediaan Barang Jadi".
     */
    public function createStandardAccount(Request $request, string $key, SystemAccountService $system, AccountService $accounts): RedirectResponse
    {
        abort_unless(config("system_accounts.{$key}") !== null, 404);

        $back = fn () => redirect()->to(route('web.settings.preferences.edit') . '#akun-default');

        if (! app(PermissionChecker::class)->can($request->user(), 'akun_perkiraan', 'create')) {
            return $back()->withErrors(['akun' => 'Anda tidak punya hak membuat akun perkiraan.'], 'akun');
        }

        $std = $this->standardAccount($key);
        if (! $std) {
            return $back()->withErrors(['akun' => 'Belum ada akun standar untuk fungsi ini. Buat akunnya di Akun Perkiraan, lalu pilih di sini.'], 'akun');
        }

        try {
            $existing = Account::query()->where('kode', $std['kode'])->first();

            if ($existing) {
                if ($existing->nama !== $std['nama']) {
                    throw new AccountException("Kode {$std['kode']} sudah dipakai akun \"{$existing->nama}\". Buat akun sendiri di Akun Perkiraan, lalu pilih di sini.");
                }
                $account = $existing;
            } else {
                $parentId = $std['parent']
                    ? Account::query()->where('kode', $std['parent'])->where('is_header', true)->where('tipe', $std['tipe'])->value('id')
                    : null;

                $account = $accounts->create([
                    'kode' => $std['kode'], 'nama' => $std['nama'], 'tipe' => $std['tipe'], 'sub_tipe' => $std['sub_tipe'],
                    'parent_id' => $parentId, 'saldo_normal' => $std['normal'],
                ], $request->user());
            }

            $system->map($key, (int) $account->getKey(), (int) $request->user()->getKey());
        } catch (AccountException $e) {
            return $back()->withErrors(['akun' => $e->getMessage()], 'akun');
        }

        $label = config("system_accounts.{$key}.label");

        return $back()->with('success', "Akun {$std['kode']} {$std['nama']} dibuat dan dipetakan sebagai \"{$label}\".");
    }

    /** Baris pertama di config/coa.php yang membawa kunci akun ini, atau null. */
    private function standardAccount(string $key): ?array
    {
        foreach (config('coa.accounts') as $row) {
            if (($row['key'] ?? null) === $key) {
                return [
                    'kode' => $row[0], 'nama' => $row[1], 'tipe' => $row[2], 'sub_tipe' => $row[3] ?? null,
                    'parent' => $row[4] ?? null, 'normal' => $row['normal'] ?? null,
                ];
            }
        }

        return null;
    }
}
