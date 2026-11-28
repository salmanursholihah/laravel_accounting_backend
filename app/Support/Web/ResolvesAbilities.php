<?php

namespace App\Support\Web;

use App\Services\Platform\Access\PermissionChecker;
use Illuminate\Http\Request;

/** Hak tambah/ubah/hapus pengguna untuk satu fitur, dipakai halaman daftar supaya tombol hanya tampil bila diizinkan. */
trait ResolvesAbilities
{
    /** @return array{create:bool, update:bool, delete:bool} */
    protected function abilities(Request $request, string $fitur): array
    {
        $checker = app(PermissionChecker::class);
        $user = $request->user();

        return [
            'create' => $checker->can($user, $fitur, 'create'),
            'update' => $checker->can($user, $fitur, 'update'),
            'delete' => $checker->can($user, $fitur, 'delete'),
        ];
    }
}
