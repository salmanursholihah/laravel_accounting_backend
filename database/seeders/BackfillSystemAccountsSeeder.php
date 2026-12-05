<?php

namespace Database\Seeders;

use App\Exceptions\AccountException;
use App\Models\Account;
use App\Models\Company;
use App\Models\CompanyUser;
use App\Models\User;
use App\Services\Accounting\ChartOfAccounts\AccountService;
use App\Services\Accounting\ChartOfAccounts\SystemAccountService;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Memperbaiki SEMUA perusahaan yang sudah ada: untuk setiap kunci akun default (config/system_accounts.php) yang belum
 * dipetakan, buat akun standar dari config/coa.php (bila belum ada) lalu petakan. Tidak menyentuh pemetaan yang sudah ada.
 *
 * Contoh kasus: perusahaan dibuat dengan template Dagang sehingga "Barang Dalam Proses" dan "Persediaan Barang Jadi" kosong.
 * Aman diulang (idempoten). Jalankan: php artisan db:seed --class=BackfillSystemAccountsSeeder
 */
class BackfillSystemAccountsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Company::query()->get() as $company) {
            app(CurrentCompany::class)->runAs($company, fn () => $this->perbaiki($company));
        }
    }

    private function perbaiki(Company $company): void
    {
        $system = app(SystemAccountService::class);
        $accounts = app(AccountService::class);

        $userId = CompanyUser::query()->where('company_id', $company->getKey())->orderBy('id')->value('user_id');
        $user = $userId ? User::query()->find($userId) : null;

        $mapped = DB::table('system_accounts')->where('company_id', $company->getKey())->pluck('account_id', 'kunci_akun');

        foreach (array_keys(config('system_accounts')) as $key) {
            if ($mapped->has($key)) {
                continue;
            }

            $std = $this->standar($key);
            if (! $std) {
                $this->warn($company, "Tidak ada akun standar untuk '{$key}', petakan manual di Preferensi.");
                continue;
            }

            try {
                $account = Account::query()->where('kode', $std['kode'])->first();
                if ($account && $account->nama !== $std['nama']) {
                    throw new AccountException("Kode {$std['kode']} dipakai akun \"{$account->nama}\".");
                }
                if (! $account) {
                    $parentId = $std['parent']
                        ? Account::query()->where('kode', $std['parent'])->where('is_header', true)->where('tipe', $std['tipe'])->value('id')
                        : null;
                    $account = $accounts->create([
                        'kode' => $std['kode'], 'nama' => $std['nama'], 'tipe' => $std['tipe'], 'sub_tipe' => $std['sub_tipe'],
                        'parent_id' => $parentId, 'saldo_normal' => $std['normal'],
                    ], $user);
                }
                $system->map($key, (int) $account->getKey(), $user?->getKey());
                $this->info($company, "{$std['kode']} {$std['nama']} dipetakan ke '{$key}'.");
            } catch (AccountException $e) {
                $this->warn($company, "'{$key}': " . $e->getMessage());
            }
        }
    }

    private function standar(string $key): ?array
    {
        foreach (config('coa.accounts') as $row) {
            if (($row['key'] ?? null) === $key) {
                return ['kode' => $row[0], 'nama' => $row[1], 'tipe' => $row[2], 'sub_tipe' => $row[3] ?? null, 'parent' => $row[4] ?? null, 'normal' => $row['normal'] ?? null];
            }
        }

        return null;
    }

    private function info(Company $c, string $msg): void
    {
        $this->command?->info("[{$c->nama}] {$msg}");
    }

    private function warn(Company $c, string $msg): void
    {
        $this->command?->warn("[{$c->nama}] {$msg}");
    }
}
