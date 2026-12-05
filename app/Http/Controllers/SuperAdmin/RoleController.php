<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\RoleOverviewService;
use Illuminate\View\View;

/** SA-6 Menu "Peran & hak akses": hanya-baca. Tidak ada nama atau email pengguna dan tidak ada data keuangan. */
class RoleController extends SaController
{
    public function index(RoleOverviewService $s): View
    {
        return view('superadmin.roles.index', ['roles' => $s->roles(), 'matrix' => $s->matrix(), 'kustom' => $s->usersPerRole()['kustom'], 'perusahaanKustom' => $s->companiesWithCustomRole()]);
    }

    public function show(string $nama, RoleOverviewService $s): View
    {
        $d = $s->detail($nama);
        abort_if($d === null, 404);

        return view('superadmin.roles.show', ['d' => $d]);
    }
}
