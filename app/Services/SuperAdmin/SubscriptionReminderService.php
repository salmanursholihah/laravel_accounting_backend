<?php

namespace App\Services\SuperAdmin;

use App\Mail\PlatformBulkMail;
use App\Services\Platform\Comms\EmailTemplateService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * SA-6d: pengingat langganan/trial hampir habis ke Owner aktif (H-7, H-3, H-1 secara bawaan) dan pemberitahuan sekali setelah berakhir.
 * Penurunan paket tidak perlu dikerjakan di sini: PlanResolver sudah memakai paket bawaan begitu berakhir_pada lewat.
 * Penagihan tetap manual. Setiap pengingat dikirim sekali (penanda di platform_state 'rem:{id langganan}:{hari}').
 */
class SubscriptionReminderService
{
    public function __construct(private EmailTemplateService $tpl)
    {
    }

    /** @return array{dikirim:int, dilewati:int} */
    public function run(): array
    {
        $hari = array_map('intval', (array) config('platform_ops.reminders.hari', [7, 3, 1]));
        $subs = DB::table('company_subscriptions as cs')
            ->join('platform_plans as p', 'p.id', '=', 'cs.plan_id')
            ->join('companies as c', 'c.id', '=', 'cs.company_id')
            ->where('cs.is_current', true)->whereIn('cs.status', ['trial', 'active'])->whereNotNull('cs.berakhir_pada')->where('c.status', 'active')
            ->get(['cs.id', 'cs.company_id', 'cs.status', 'cs.berakhir_pada', 'p.nama as paket', 'c.nama as perusahaan']);

        $dikirim = 0;
        $lewat = 0;
        foreach ($subs as $s) {
            $sisa = (int) Carbon::today()->diffInDays(Carbon::parse($s->berakhir_pada)->startOfDay(), false);
            if (in_array($sisa, $hari, true)) {
                $kode = $s->status === 'trial' ? 'pengingat_trial' : 'pengingat_langganan';
                $key = "rem:{$s->id}:{$sisa}";
            } elseif ($sisa < 0 && $sisa >= -3) {
                $kode = 'langganan_berakhir';
                $key = "rem:{$s->id}:x";
            } else {
                continue;
            }
            if (DB::table('platform_state')->where('kunci', $key)->exists() || ! config('platform_ops.reminders.email', true)) {
                $lewat++;

                continue;
            }
            $ok = 0;
            foreach ($this->owners((int) $s->company_id) as $o) {
                $r = $this->tpl->render($kode, ['nama_pemilik' => $o->name, 'nama_perusahaan' => $s->perusahaan, 'nama_paket' => $s->paket, 'berakhir_pada' => Carbon::parse($s->berakhir_pada)->format('d/m/Y'), 'sisa_hari' => max(0, $sisa)]);
                try {
                    Mail::to($o->email)->send(new PlatformBulkMail($r['subjek'], $r['isi']));
                    $ok++;
                } catch (Throwable $e) {
                    Log::warning('Pengingat langganan gagal dikirim: ' . $e::class);
                }
            }
            if ($ok > 0) {
                $dikirim += $ok;
                DB::table('platform_state')->updateOrInsert(['kunci' => $key], ['nilai_json' => json_encode(['at' => now()->toDateTimeString()]), 'updated_at' => now()]);
            }
        }

        return ['dikirim' => $dikirim, 'dilewati' => $lewat];
    }

    private function owners(int $companyId): array
    {
        return DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.company_id', $companyId)->where('cu.status', 'active')->where('r.nama', 'Owner')->where('u.status', 'active')->whereNotNull('u.email')
            ->get(['u.name', 'u.email'])->all();
    }
}
