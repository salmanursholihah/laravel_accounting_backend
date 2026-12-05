<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\Platform\Branding\PlatformBranding;
use App\Services\SuperAdmin\BrandingAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** Menu 13: tampilan platform (nama, warna, logo). Rute logo bersifat publik karena dipakai halaman login. */
class BrandingController extends SaController
{
    public function index(): View
    {
        return view('superadmin.branding.index', ['b' => PlatformBranding::get(), 'defaults' => PlatformBranding::DEFAULTS]);
    }

    public function update(Request $r, BrandingAdminService $s): RedirectResponse
    {
        $hex = ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'];
        $d = $r->validate([
            'nama' => ['required', 'string', 'max:40'], 'warna_utama' => $hex, 'warna_aksen' => $hex, 'warna_rail' => $hex,
            'logo' => ['nullable', 'file', 'max:512', 'mimes:png,jpg,jpeg,webp'],
        ], ['logo.max' => 'Ukuran logo maksimal 512 KB.', 'logo.mimes' => 'Logo harus PNG, JPEG, atau WebP.', '*.regex' => 'Warna harus berformat #RRGGBB.']);
        $alasan = $this->reason($r);

        return $this->act(fn () => $s->update($r->user(), $d, $r->file('logo'), $r->boolean('hapus_logo'), $alasan), 'Tampilan platform diperbarui.');
    }

    public function reset(Request $r, BrandingAdminService $s): RedirectResponse
    {
        $alasan = $this->reason($r);

        return $this->act(fn () => $s->reset($r->user(), $alasan), 'Tampilan dikembalikan ke bawaan.');
    }

    public function logo(): Response
    {
        $l = PlatformBranding::logo();
        abort_if($l === null, 404);

        return response($l['bin'], 200, [
            'Content-Type' => $l['mime'], 'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400', 'Content-Security-Policy' => "default-src 'none'; img-src 'self'",
        ]);
    }
}
