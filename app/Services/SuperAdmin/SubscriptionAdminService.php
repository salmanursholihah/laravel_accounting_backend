<?php

namespace App\Services\SuperAdmin;

use App\Models\Company;
use App\Models\PlatformAuditLog;
use App\Models\User;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/** Langganan manual: Super Admin mengatur paket dan masa aktif dengan tangan. Tiap perubahan = baris baru (riwayat utuh). Tanpa pembayaran otomatis. */
class SubscriptionAdminService
{
    public function assign(User $actor, Company $c, int $planId, string $mode, ?string $mulai, ?string $berakhir, string $reason): void
    {
        if (! in_array($mode, ['trial', 'active'], true)) {
            throw new DomainException('Mode harus trial atau active.');
        }
        DB::transaction(function () use ($actor, $c, $planId, $mode, $mulai, $berakhir, $reason) {
            $co = Company::query()->whereKey($c->getKey())->lockForUpdate()->firstOrFail();
            if ($co->status === 'closed') {
                throw new DomainException('Perusahaan yang sudah ditutup tidak bisa diberi paket.');
            }
            $plan = DB::table('platform_plans')->where('id', $planId)->first();
            if (! $plan || ! $plan->is_active) {
                throw new DomainException('Paket tidak ditemukan atau tidak aktif.');
            }
            $start = CarbonImmutable::parse($mulai ?: now()->toDateString());
            if ($berakhir) {
                $end = CarbonImmutable::parse($berakhir);
            } elseif ($mode === 'trial') {
                if ((int) $plan->trial_days <= 0) {
                    throw new DomainException('Paket ini tidak punya masa trial. Pilih mode aktif atau isi tanggal berakhir.');
                }
                $end = $start->addDays((int) $plan->trial_days);
            } else {
                $end = $plan->masa_aktif_hari ? $start->addDays((int) $plan->masa_aktif_hari) : null;
            }
            if ($end && $end->lte($start)) {
                throw new DomainException('Tanggal berakhir harus setelah tanggal mulai.');
            }

            $cur = DB::table('company_subscriptions')->where('company_id', $co->getKey())->where('is_current', true)->lockForUpdate()->first();
            $curPlan = $cur ? DB::table('platform_plans')->where('id', $cur->plan_id)->first() : null;
            $jenis = ! $curPlan ? 'tetapkan' : ($plan->urutan > $curPlan->urutan ? 'naik' : ($plan->urutan < $curPlan->urutan ? 'turun' : 'tetapkan'));

            $this->replace($cur, [
                'company_id' => $co->getKey(), 'plan_id' => $plan->id, 'status' => $mode, 'mulai_pada' => $start->toDateString(),
                'berakhir_pada' => $end?->toDateString(), 'jenis' => $jenis, 'alasan' => $reason, 'created_by' => $actor->getKey(),
            ]);
            PlatformAuditLog::record($actor, 'subscription.assign', 'company', (int) $co->getKey(), $co->nama, $reason, [
                'dari' => $curPlan?->kode, 'ke' => $plan->kode, 'jenis' => $jenis, 'mode' => $mode, 'berakhir' => $end?->toDateString(),
            ]);
        });
    }

    /** Perpanjang paket berjalan sampai tanggal baru (harus lebih jauh dari tanggal berakhir sekarang). Bila sudah kedaluwarsa, masa baru dimulai hari ini. */
    public function extend(User $actor, Company $c, string $newEnd, string $reason): void
    {
        DB::transaction(function () use ($actor, $c, $newEnd, $reason) {
            $co = Company::query()->whereKey($c->getKey())->lockForUpdate()->firstOrFail();
            $cur = DB::table('company_subscriptions')->where('company_id', $co->getKey())->where('is_current', true)->lockForUpdate()->first();
            if (! $cur) {
                throw new DomainException('Perusahaan belum punya langganan. Tetapkan paket dulu.');
            }
            if ($cur->berakhir_pada === null) {
                throw new DomainException('Langganan ini tanpa batas waktu; tidak ada yang perlu diperpanjang.');
            }
            $end = CarbonImmutable::parse($newEnd);
            if ($end->lte(CarbonImmutable::parse($cur->berakhir_pada))) {
                throw new DomainException('Tanggal baru harus lebih jauh dari tanggal berakhir saat ini (' . $cur->berakhir_pada . ').');
            }
            $expired = $cur->berakhir_pada < now()->toDateString();
            $this->replace($cur, [
                'company_id' => $co->getKey(), 'plan_id' => $cur->plan_id, 'status' => 'active', 'mulai_pada' => $expired ? now()->toDateString() : $cur->mulai_pada,
                'berakhir_pada' => $end->toDateString(), 'jenis' => 'perpanjang', 'alasan' => $reason, 'created_by' => $actor->getKey(),
            ]);
            PlatformAuditLog::record($actor, 'subscription.extend', 'company', (int) $co->getKey(), $co->nama, $reason, ['dari' => $cur->berakhir_pada, 'ke' => $end->toDateString()]);
        });
    }

    private function replace(?object $cur, array $new): void
    {
        if ($cur) {
            DB::table('company_subscriptions')->where('id', $cur->id)->update(['is_current' => false]);
        }
        DB::table('company_subscriptions')->insert($new + ['is_current' => true, 'created_at' => now()]);
    }
}
