<?php

namespace App\Jobs;

use App\Mail\PlatformBulkMail;
use App\Services\Platform\Branding\PlatformBranding;
use App\Services\Platform\Comms\BulkRecipientLog;
use App\Services\Platform\Comms\EmailTemplateService;
use App\Services\SuperAdmin\CommsAdminService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Kirim satu email massal ke semua Owner perusahaan aktif. Satu galat tidak menghentikan yang lain; status akhir dicatat di barisnya. */
class SendPlatformBulkEmail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public int $bulkEmailId)
    {
    }

    public function handle(CommsAdminService $comms, EmailTemplateService $tpl): void
    {
        // Klaim atomik: hanya satu pekerja yang memproses, dan hanya dari status mengantre.
        $claimed = DB::table('platform_bulk_emails')->where('id', $this->bulkEmailId)->where('status', 'mengantre')->update(['status' => 'mengirim', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }
        $mail = DB::table('platform_bulk_emails')->where('id', $this->bulkEmailId)->first();
        $ok = $gagal = 0;
        $galat = [];
        // SA-10: tampilan dibaca sekali per pengiriman, bukan per penerima
        $brand = PlatformBranding::get();
        $logo = $brand['ada_logo'] ? PlatformBranding::logo() : null;
        foreach ($comms->ownerRecipients() as $r) {
            try {
                $m = $tpl->render('email_massal', ['subjek' => $mail->subjek, 'isi' => $mail->isi, 'nama_pemilik' => $r->name]);
                Mail::to($r->email, $r->name)->send(new PlatformBulkMail($m['subjek'], $m['isi'], $brand, $logo));
                $ok++;
                BulkRecipientLog::record($mail->id, $r->email, true);
            } catch (\Throwable $e) {
                $gagal++;
                BulkRecipientLog::record($mail->id, $r->email, false, $e);
                if (count($galat) < 5) {
                    $galat[] = mb_substr(class_basename($e) . ': ' . preg_replace('/[\w.+-]+@[\w-]+\.[\w.-]+/', '[email]', $e->getMessage()), 0, 200);
                }
            }
        }
        DB::table('platform_bulk_emails')->where('id', $mail->id)->update([
            'status' => $gagal > 0 ? 'sebagian_gagal' : 'terkirim', 'jumlah_terkirim' => $ok, 'jumlah_gagal' => $gagal,
            'galat_json' => $galat ? json_encode($galat) : null, 'dikirim_pada' => now(), 'updated_at' => now(),
        ]);
    }
}
