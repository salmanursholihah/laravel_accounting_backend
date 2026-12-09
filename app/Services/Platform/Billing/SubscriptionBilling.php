<?php

namespace App\Services\Platform\Billing;

use App\Models\Company;
use App\Models\PlatformAuditLog;
use App\Models\User;
use App\Services\Integration\Midtrans\MidtransAdapter;
use App\Services\Platform\Integrations\PlatformIntegrations;
use App\Services\Platform\Plans\PlanResolver;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * SA-13: perusahaan memilih paket lalu membayar lewat Midtrans PLATFORM (kunci dari menu Integrasi Super Admin, bukan kunci tenant).
 * Satu pembayaran = satu masa aktif paket (platform_plans.masa_aktif_hari, 30 hari bila kosong) seharga platform_plans.harga_bulanan.
 * Hanya pembayaran lunas yang mengubah langganan; gagal/kedaluwarsa/batal hanya mengubah status tagihan.
 * Pembayaran yang sama tidak pernah memperpanjang dua kali (status tagihan dikunci, lalu dicek "paid").
 */
class SubscriptionBilling
{
    public const DURASI_BAWAAN = 30;

    public function __construct(private PlatformIntegrations $pi, private PlanResolver $plans)
    {
    }

    public function enabled(): bool
    {
        return $this->pi->active('midtrans') && ! empty($this->pi->secrets('midtrans')['server_key'] ?? null);
    }

    public function adapter(): MidtransAdapter
    {
        if (! $this->enabled()) {
            throw new DomainException('Pembayaran langganan online belum diaktifkan oleh platform. Hubungi admin platform.');
        }
        $mode = ($this->pi->meta('midtrans')['mode'] ?? 'sandbox') === 'live' ? 'live' : 'sandbox';

        return new MidtransAdapter((string) $this->pi->secrets('midtrans')['server_key'], $mode);
    }

    /** Konfigurasi popup Snap; null bila client key belum diisi (maka halaman bayar Midtrans bawaan yang dipakai). */
    public function snap(): ?array
    {
        $key = trim((string) ($this->pi->secrets('midtrans')['client_key'] ?? ''));
        if (! $this->enabled() || $key === '') {
            return null;
        }
        $live = ($this->pi->meta('midtrans')['mode'] ?? 'sandbox') === 'live';

        return ['client_key' => $key, 'snap_js' => ($live ? 'https://app.midtrans.com' : 'https://app.sandbox.midtrans.com') . '/snap/snap.js'];
    }

    /** Paket yang bisa dibeli online: aktif dan berharga. Paket gratis/tanpa harga hanya ditetapkan Super Admin. */
    public function purchasablePlans(): \Illuminate\Support\Collection
    {
        return DB::table('platform_plans')->where('is_active', true)->where('harga_bulanan', '>', 0)->orderBy('urutan')->get();
    }

    public function invoicesFor(int $companyId, int $limit = 10): \Illuminate\Support\Collection
    {
        return DB::table('platform_subscription_invoices')->where('company_id', $companyId)->orderByDesc('id')->limit($limit)->get();
    }

    /** @return object baris tagihan (pending) berisi payment_url. */
    public function checkout(User $user, Company $company, int $planId): object
    {
        $plan = DB::table('platform_plans')->where('id', $planId)->first();
        if (! $plan || ! $plan->is_active || (float) $plan->harga_bulanan <= 0) {
            throw new DomainException('Paket ini tidak tersedia untuk dibeli online.');
        }
        if ($company->status === 'closed') {
            throw new DomainException('Perusahaan yang sudah ditutup tidak bisa berlangganan.');
        }

        $state = $this->plans->for((int) $company->getKey());
        if ($state['mode'] === 'plan' && $state['plan'] && $state['subscription']) {
            if ((int) $state['plan']->urutan > (int) $plan->urutan) {
                throw new DomainException('Penurunan paket diatur oleh admin platform. Hubungi admin platform.');
            }
            if ((int) $state['plan']->id === (int) $plan->id && $state['subscription']->berakhir_pada === null) {
                throw new DomainException('Paket ini sudah aktif tanpa batas waktu; tidak perlu dibayar.');
            }
        }

        // Tagihan belum dibayar untuk paket yang sama dipakai ulang (hindari tagihan ganda karena klik berulang).
        $ada = DB::table('platform_subscription_invoices')
            ->where('company_id', $company->getKey())->where('plan_id', $plan->id)->where('status', 'pending')
            ->whereNotNull('payment_url')->where('created_at', '>=', now()->subHours(20))->orderByDesc('id')->first();
        if ($ada) {
            return $ada;
        }

        $jumlah = (int) round((float) $plan->harga_bulanan);
        $durasi = $plan->masa_aktif_hari ? (int) $plan->masa_aktif_hari : self::DURASI_BAWAAN;
        $orderId = 'SUB-' . $company->getKey() . '-' . now()->format('ymdHis') . '-' . Str::upper(Str::random(4));

        // Panggilan ke Midtrans dilakukan SEBELUM baris dibuat: bila gagal, tidak ada tagihan yatim.
        $res = $this->adapter()->createPayment($orderId, $jumlah, ['first_name' => mb_substr((string) $company->nama, 0, 50), 'email' => $user->email], 'Langganan ' . $plan->nama, route('web.subscription.index'));

        $id = DB::table('platform_subscription_invoices')->insertGetId([
            'order_id' => $orderId, 'company_id' => $company->getKey(), 'plan_id' => $plan->id, 'plan_kode' => $plan->kode, 'plan_nama' => $plan->nama,
            'jumlah' => $jumlah, 'durasi_hari' => $durasi, 'status' => 'pending', 'snap_token' => $res['token'] ?? null,
            'payment_url' => $res['payment_url'], 'created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::table('platform_subscription_invoices')->where('id', $id)->first();
    }

    /** Notifikasi Midtrans. @return array{0:int,1:array} kode HTTP + isi */
    public function handleNotification(array $p): array
    {
        $inv = DB::table('platform_subscription_invoices')->where('order_id', (string) ($p['order_id'] ?? ''))->first();
        if (! $inv) {
            return [404, ['message' => 'order tidak dikenal']];
        }
        try {
            $adapter = $this->adapter();
        } catch (DomainException) {
            return [503, ['message' => 'integrasi nonaktif']]; // bukan 200: supaya Midtrans mencoba kirim ulang
        }
        if (! $adapter->validSignature($p)) {
            return [403, ['message' => 'tanda tangan tidak valid']];
        }
        if (! $this->amountMatches($inv, $p['gross_amount'] ?? null)) {
            return [422, ['message' => 'jumlah tidak cocok dengan tagihan']];
        }

        return [200, ['message' => $this->applyStatus((int) $inv->id, $p)]];
    }

    /** Tombol "Cek status": baca langsung dari API Midtrans (tanpa webhook, cocok untuk tes lokal). */
    public function sync(int $invoiceId): string
    {
        $inv = DB::table('platform_subscription_invoices')->where('id', $invoiceId)->first();
        if (! $inv) {
            throw new DomainException('Tagihan tidak ditemukan.');
        }
        if ($inv->status === 'paid') {
            return 'sudah diproses';
        }
        $res = $this->adapter()->status((string) $inv->order_id);
        if ((string) ($res['status_code'] ?? '') === '404' || empty($res['transaction_status'])) {
            throw new DomainException('Belum ada transaksi di Midtrans untuk tagihan ini. Selesaikan pembayaran di halaman Midtrans dulu.');
        }
        if (($res['order_id'] ?? null) !== $inv->order_id || ! $this->amountMatches($inv, $res['gross_amount'] ?? null)) {
            throw new DomainException('Data dari Midtrans tidak cocok dengan tagihan ini.');
        }

        return $this->applyStatus((int) $inv->id, $res);
    }

    private function amountMatches(object $inv, mixed $gross): bool
    {
        return is_numeric($gross) && (int) round((float) $gross) === (int) $inv->jumlah;
    }

    private function applyStatus(int $invoiceId, array $p): string
    {
        return DB::transaction(function () use ($invoiceId, $p) {
            $inv = DB::table('platform_subscription_invoices')->where('id', $invoiceId)->lockForUpdate()->first();
            if ($inv->status === 'paid') {
                return 'sudah diproses'; // notifikasi ganda: tidak memperpanjang lagi
            }
            $status = (string) ($p['transaction_status'] ?? '');
            $paid = $status === 'settlement' || ($status === 'capture' && ($p['fraud_status'] ?? 'accept') === 'accept');
            $info = [
                'payment_type' => isset($p['payment_type']) ? mb_substr((string) $p['payment_type'], 0, 40) : $inv->payment_type,
                'transaction_id' => isset($p['transaction_id']) ? mb_substr((string) $p['transaction_id'], 0, 64) : $inv->transaction_id,
                'updated_at' => now(),
            ];
            if ($paid) {
                DB::table('platform_subscription_invoices')->where('id', $inv->id)->update($info + ['status' => 'paid', 'dibayar_pada' => now()]);
                $this->activate($inv);

                return 'paid';
            }
            $peta = ['expire' => 'expired', 'cancel' => 'canceled', 'deny' => 'failed'];
            if ($inv->status === 'pending' && isset($peta[$status])) {
                DB::table('platform_subscription_invoices')->where('id', $inv->id)->update($info + ['status' => $peta[$status]]);

                return $peta[$status];
            }

            return 'diabaikan'; // pending, refund, chargeback, dan status lain: tidak mengubah apa pun
        });
    }

    private function activate(object $inv): void
    {
        $co = Company::query()->whereKey($inv->company_id)->lockForUpdate()->first();
        $plan = DB::table('platform_plans')->where('id', $inv->plan_id)->first();
        if (! $co || $co->status === 'closed' || ! $plan) {
            $this->tidakDiterapkan($inv, $co, 'Pembayaran diterima, tetapi perusahaan sudah ditutup atau paket dihapus. Tangani manual.');

            return;
        }

        $today = CarbonImmutable::today();
        $cur = DB::table('company_subscriptions')->where('company_id', $co->getKey())->where('is_current', true)->lockForUpdate()->first();
        $curPlan = $cur ? DB::table('platform_plans')->where('id', $cur->plan_id)->first() : null;
        $berlaku = $cur && $cur->status !== 'cancelled' && ($cur->berakhir_pada === null || $cur->berakhir_pada >= $today->toDateString());
        $sama = $berlaku && $curPlan && (int) $curPlan->id === (int) $plan->id;

        if ($sama && $cur->berakhir_pada === null) {
            $this->tidakDiterapkan($inv, $co, 'Pembayaran diterima, tetapi paket ini sudah aktif tanpa batas waktu. Tangani manual (mis. pengembalian dana).');

            return;
        }
        if ($sama) {
            $mulai = CarbonImmutable::parse($cur->mulai_pada);
            $dasar = CarbonImmutable::parse($cur->berakhir_pada)->max($today);
            $jenis = 'perpanjang';
        } else {
            $mulai = $today;
            $dasar = $today;
            $jenis = ! $curPlan ? 'tetapkan' : ((int) $plan->urutan > (int) $curPlan->urutan ? 'naik' : ((int) $plan->urutan < (int) $curPlan->urutan ? 'turun' : 'tetapkan'));
        }
        $akhir = $dasar->addDays((int) $inv->durasi_hari);

        if ($cur) {
            DB::table('company_subscriptions')->where('id', $cur->id)->update(['is_current' => false]);
        }
        $subId = DB::table('company_subscriptions')->insertGetId([
            'company_id' => $co->getKey(), 'plan_id' => $plan->id, 'status' => 'active', 'mulai_pada' => $mulai->toDateString(),
            'berakhir_pada' => $akhir->toDateString(), 'is_current' => true, 'jenis' => $jenis, 'alasan' => 'Pembayaran Midtrans ' . $inv->order_id,
            'created_by' => $inv->created_by, 'created_at' => now(),
        ]);
        DB::table('platform_subscription_invoices')->where('id', $inv->id)->update(['subscription_id' => $subId]);

        PlatformAuditLog::record(null, 'subscription.paid', 'company', (int) $co->getKey(), $co->nama, 'Pembayaran Midtrans ' . $inv->order_id, [
            'order_id' => $inv->order_id, 'dari' => $curPlan?->kode, 'ke' => $plan->kode, 'jenis' => $jenis, 'jumlah' => (int) $inv->jumlah, 'berakhir' => $akhir->toDateString(),
        ]);
    }

    private function tidakDiterapkan(object $inv, ?Company $co, string $catatan): void
    {
        DB::table('platform_subscription_invoices')->where('id', $inv->id)->update(['catatan' => mb_substr($catatan, 0, 255)]);
        PlatformAuditLog::record(null, 'subscription.paid_not_applied', 'company', (int) $inv->company_id, $co?->nama, 'Pembayaran Midtrans ' . $inv->order_id, [
            'order_id' => $inv->order_id, 'jumlah' => (int) $inv->jumlah, 'catatan' => $catatan,
        ]);
    }
}
