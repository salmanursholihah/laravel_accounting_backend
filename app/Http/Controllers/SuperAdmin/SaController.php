<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Dasar controller Super Admin: alasan wajib untuk aksi sensitif dan penanganan galat aturan. */
abstract class SaController extends Controller
{
    protected function reason(Request $request): string
    {
        return (string) $request->validate(
            ['alasan' => ['required', 'string', 'min:5', 'max:500']],
            ['alasan.required' => 'Alasan wajib diisi.', 'alasan.min' => 'Alasan minimal 5 karakter.'],
        )['alasan'];
    }

    protected function act(Closure $fn, string $ok): RedirectResponse
    {
        try {
            $fn();
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()])->withInput();
        }

        return back()->with('success', $ok);
    }
}
