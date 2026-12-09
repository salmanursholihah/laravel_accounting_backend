<?php

namespace App\Http\Controllers\Web\Platform;

use App\Http\Controllers\Controller;
use App\Services\Platform\Billing\SubscriptionBilling;
use App\Services\Platform\Plans\PlanResolver;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * SA-13: halaman Langganan perusahaan (/panel/langganan). Semua anggota boleh MELIHAT paket dan tagihan;
 * hanya Owner yang boleh memilih paket dan membayar. Pembayaran lewat Midtrans platform; paket baru aktif setelah pembayaran lunas.
 */
class SubscriptionController extends Controller
{
    private const HASIL = [
        'paid' => 'Pembayaran diterima. Langganan sudah aktif.',
        'sudah diproses' => 'Tagihan ini sudah lunas dan sudah diproses.',
        'expired' => 'Tagihan kedaluwarsa. Pilih paket lagi untuk membuat tagihan baru.',
        'canceled' => 'Pembayaran dibatalkan.',
        'failed' => 'Pembayaran ditolak.',
        'diabaikan' => 'Pembayaran belum selesai di Midtrans.',
    ];

    public function index(CurrentCompany $current, PlanResolver $plans, SubscriptionBilling $billing): View
    {
        $cid = $current->id();

        return view('pages.platform.subscription.index', [
            'state' => $plans->for($cid),
            'plans' => $billing->purchasablePlans(),
            'invoices' => $billing->invoicesFor($cid),
            'online' => $billing->enabled(),
            'isOwner' => $this->isOwner($current),
        ]);
    }

    public function checkout(Request $request, CurrentCompany $current, SubscriptionBilling $billing): RedirectResponse
    {
        $d = $request->validate(['plan_id' => ['required', 'integer']]);
        if (! $this->isOwner($current)) {
            return back()->withErrors(['form' => 'Hanya Owner yang dapat memilih paket dan membayar langganan.']);
        }
        try {
            $inv = $billing->checkout($request->user(), $current->company(), (int) $d['plan_id']);
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return $billing->snap() && $inv->snap_token ? redirect()->route('web.subscription.pay', $inv->id) : redirect()->away($inv->payment_url);
    }

    /** Halaman bayar buatan sendiri: popup Midtrans Snap di dalam aplikasi. Hanya Owner; tagihan harus milik perusahaan aktif dan masih pending. */
    public function pay(int $id, CurrentCompany $current, SubscriptionBilling $billing): View|RedirectResponse
    {
        $inv = DB::table('platform_subscription_invoices')->where('id', $id)->where('company_id', $current->id())->first();
        if (! $inv) {
            abort(404);
        }
        if (! $this->isOwner($current)) {
            return redirect()->route('web.subscription.index')->withErrors(['form' => 'Hanya Owner yang dapat membayar langganan.']);
        }
        if ($inv->status !== 'pending') {
            return redirect()->route('web.subscription.index')->with('error', 'Tagihan ini sudah tidak menunggu pembayaran.');
        }
        $snap = $billing->snap();
        if (! $snap || ! $inv->snap_token) {
            return $inv->payment_url ? redirect()->away($inv->payment_url) : redirect()->route('web.subscription.index');
        }

        return view('pages.platform.subscription.pay', ['inv' => $inv, 'snap' => $snap, 'company' => $current->company()]);
    }

    public function sync(int $id, CurrentCompany $current, SubscriptionBilling $billing): RedirectResponse
    {
        if (! DB::table('platform_subscription_invoices')->where('id', $id)->where('company_id', $current->id())->exists()) {
            abort(404); // tagihan perusahaan lain = 404
        }
        try {
            $hasil = $billing->sync($id);
        } catch (DomainException $e) {
            return back()->withErrors(['form' => $e->getMessage()]);
        }

        return redirect()->route('web.subscription.index')->with($hasil === 'paid' ? 'success' : 'error', self::HASIL[$hasil] ?? 'Status diperbarui.');
    }

    private function isOwner(CurrentCompany $current): bool
    {
        $role = $current->membership()?->role;

        return $role !== null && $role->is_sistem && $role->nama === 'Owner';
    }
}
