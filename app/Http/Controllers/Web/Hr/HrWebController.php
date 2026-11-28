<?php

namespace App\Http\Controllers\Web\Hr;

use App\Exceptions\HrException;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/** Dasar controller Web untuk Kontak, Karyawan, Gaji/Tunjangan: memetakan HrException ke 404 atau pesan formulir. */
abstract class HrWebController extends Controller
{
    /** Untuk simpan/ubah: 404 bila data tidak ada, selain itu kembali ke formulir dengan pesan dari service. */
    protected function fail(HrException $e): RedirectResponse
    {
        if ($e->status === 404) {
            abort(404);
        }

        return back()->withInput()->withErrors(['form' => $e->getMessage()]);
    }

    /** Untuk hapus: 404 bila data tidak ada, selain itu kembali ke daftar dengan pesan galat. */
    protected function failToList(HrException $e, string $route): RedirectResponse
    {
        if ($e->status === 404) {
            abort(404);
        }

        return redirect()->route($route)->with('error', $e->getMessage());
    }

    /** Untuk halaman ubah: data tidak ada = 404. */
    protected function notFound(HrException $e): never
    {
        if ($e->status === 404) {
            abort(404);
        }

        throw $e;
    }
}
