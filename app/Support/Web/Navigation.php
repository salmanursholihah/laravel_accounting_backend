<?php

namespace App\Support\Web;

use App\Models\User;
use App\Services\Platform\Access\PermissionChecker;

/** Menu samping halaman Web. Tambahkan fitur baru di sini; item disaring menurut hak 'view' pengguna. */
final class Navigation
{
    public function __construct(private PermissionChecker $checker)
    {
    }

    /** @return list<array{label:string, route:string, match:string, fitur:?string}> */
    public function items(?User $user): array
    {
        $all = [
            ['label' => 'Beranda', 'route' => 'web.dashboard', 'match' => 'web.dashboard', 'fitur' => null],
            ['label' => 'Syarat Pembayaran', 'route' => 'web.accounting.payment-terms.index', 'match' => 'web.accounting.payment-terms.*', 'fitur' => 'syarat_pembayaran'],
        ];

        return array_values(array_filter($all, fn (array $i) => $i['fitur'] === null
            || ($user !== null && $this->checker->can($user, $i['fitur'], 'view'))));
    }
}
