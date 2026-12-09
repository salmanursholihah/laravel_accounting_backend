<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\Platform\Landing\LandingContent;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Menu "Halaman depan": isi landing page (hero, fitur, harga, FAQ, dst.) diatur Super Admin. Isi bukan data tenant, tapi perubahan tetap masuk log platform. */
class LandingController extends SaController
{
    public function index(): View
    {
        return view('superadmin.landing.index', ['schema' => LandingContent::schema(), 'all' => LandingContent::all()]);
    }

    public function edit(string $kunci): View
    {
        $schema = LandingContent::schema();
        abort_unless(isset($schema[$kunci]), 404);

        return view('superadmin.landing.edit', ['kunci' => $kunci, 's' => $schema[$kunci], 'c' => LandingContent::all()[$kunci]]);
    }

    public function update(Request $r, string $kunci): RedirectResponse
    {
        abort_unless(isset(LandingContent::schema()[$kunci]), 404);
        $d = $r->validate(LandingContent::rules($kunci), ['*.regex' => 'Tautan harus diawali https://, http://, /, #, mailto: atau tel:.']);
        $isi = LandingContent::normalize($kunci, (array) ($d['f'] ?? []), (array) ($d['i'] ?? []));
        $toggle = LandingContent::schema()[$kunci]['toggle'];
        $aktif = $toggle ? $r->boolean('aktif') : true;

        return $this->act(fn () => LandingContent::save($r->user(), $kunci, $isi, $aktif, $d['catatan'] ?? null), 'Bagian "' . LandingContent::schema()[$kunci]['label'] . '" disimpan.');
    }

    public function toggle(Request $r, string $kunci): RedirectResponse
    {
        return $this->act(fn () => LandingContent::setActive($r->user(), $kunci, $r->boolean('aktif')), 'Status bagian diperbarui.');
    }

    public function order(Request $r): RedirectResponse
    {
        $d = $r->validate(['urutan' => ['required', 'array'], 'urutan.*' => ['required', 'integer', 'min:0', 'max:99']]);

        return $this->act(fn () => LandingContent::saveOrder($r->user(), $d['urutan']), 'Urutan bagian disimpan.');
    }

    public function reset(Request $r, string $kunci): RedirectResponse
    {
        try {
            LandingContent::reset($r->user(), $kunci);
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('sa.landing.index')->with('success', 'Bagian dikembalikan ke isi bawaan.');
    }
}
