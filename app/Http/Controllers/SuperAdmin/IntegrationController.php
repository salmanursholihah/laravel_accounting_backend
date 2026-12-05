<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\Platform\Integrations\PlatformIntegrations as PI;
use App\Services\SuperAdmin\IntegrationAdminService;
use App\Services\SuperAdmin\WebhookMonitor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use App\Mail\PlatformBulkMail;
use App\Models\PlatformAuditLog;

/** Menu 8: integrasi platform. Rahasia hanya tampil tersamar; pantauan webhook hanya jumlah. */
class IntegrationController extends SaController
{
    private const RULES = [
        'ai' => ['model' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'], 'status' => ['required', 'in:aktif,nonaktif']],
        'smtp' => [
            'host' => ['nullable', 'string', 'max:190'], 'port' => ['nullable', 'integer', 'min:1', 'max:65535'], 'username' => ['nullable', 'string', 'max:190'],
            'encryption' => ['required', 'in:tls,ssl,none'], 'from_address' => ['nullable', 'email', 'max:190'], 'from_name' => ['nullable', 'string', 'max:120'], 'status' => ['required', 'in:aktif,nonaktif'],
        ],
        'midtrans' => ['mode' => ['required', 'in:sandbox,live'], 'status' => ['required', 'in:aktif,nonaktif']],
    ];

    public function index(PI $pi, WebhookMonitor $wm): View
    {
        $cards = [];
        foreach (PI::DEF as $k => $def) {
            $cards[$k] = ['def' => $def, 'meta' => $pi->meta($k), 'masked' => $pi->masked($k)];
        }

        return view('superadmin.integrations.index', ['cards' => $cards, 'webhook' => $wm->summary()]);
    }

    public function update(Request $r, string $kunci, IntegrationAdminService $s): RedirectResponse
    {
        abort_unless(isset(self::RULES[$kunci]), 404);
        $d = $r->validate(self::RULES[$kunci] + ['rahasia' => ['nullable', 'array'], 'rahasia.*' => ['nullable', 'string', 'max:500'], 'hapus' => ['nullable', 'array'], 'hapus.*' => ['string', 'max:40']]);
        $reason = $this->reason($r);

        return $this->act(fn () => $s->save($r->user(), $kunci, array_intersect_key($d, self::RULES[$kunci]), (array) ($d['rahasia'] ?? []), (array) ($d['hapus'] ?? []), $reason), 'Integrasi diperbarui.');
    }

    /** SA-6d: kirim satu email uji lewat pengaturan SMTP yang berlaku. Alamat tujuan tidak disimpan di audit; galat hanya nama kelas dan pesan singkat. */
    public function smtpTest(Request $r, PI $pi): RedirectResponse
    {
        $to = $r->validate(['tujuan' => ['required', 'email', 'max:190']])['tujuan'];
        $reason = $this->reason($r);
        $pi->applyMail();
        try {
            Mail::to($to)->send(new PlatformBulkMail('Uji SMTP platform', "Ini email uji dari menu Integrasi Super Admin.\nJika Anda menerimanya, pengaturan SMTP berfungsi."));
        } catch (\Throwable $e) {
            PlatformAuditLog::record($r->user(), 'integration.smtp_test', 'integration', null, 'smtp', $reason, ['hasil' => 'gagal', 'galat' => class_basename($e)]);

            return back()->withErrors(['form' => 'Gagal mengirim: ' . class_basename($e) . ' — ' . mb_substr(strtok($e->getMessage(), "\n") ?: '', 0, 160)]);
        }
        PlatformAuditLog::record($r->user(), 'integration.smtp_test', 'integration', null, 'smtp', $reason, ['hasil' => 'terkirim']);

        return back()->with('success', 'Email uji dikirim. Periksa kotak masuk (atau log bila MAIL_MAILER=log).');
    }
}
