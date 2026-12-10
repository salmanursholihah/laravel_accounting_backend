<?php

namespace App\Jobs\Registrasi;

use App\Mail\PlatformBulkMail;
use App\Services\Platform\Comms\EmailTemplateService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Email alur registrasi (verifikasi, pendaftar baru, disetujui, ditolak). Templat dari Super Admin
 * (platform_email_templates) dengan cadangan config/comms.php, dikirim lewat SMTP platform
 * (PlatformIntegrations::applyMail dijalankan saat proses/worker boot). Gagal kirim hanya dicatat.
 */
class SendRegistrasiMail implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    public function __construct(
        public string $kodeTemplat,
        public string $email,
        public array $vars,
        public string $footer,
    ) {
    }

    public function handle(EmailTemplateService $tpl): void
    {
        $r = $tpl->render($this->kodeTemplat, $this->vars);
        Mail::to($this->email)->send(new PlatformBulkMail($r['subjek'], $r['isi'], null, null, $this->footer));
    }

    public function failed(?Throwable $e): void
    {
        Log::warning('Email registrasi gagal dikirim', ['templat' => $this->kodeTemplat, 'galat' => $e ? $e::class : null]);
    }
}
