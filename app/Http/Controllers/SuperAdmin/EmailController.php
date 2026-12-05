<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Services\SuperAdmin\CommsAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Menu 11: email massal ke Owner dan templat email sistem. Alamat penerima tidak ditampilkan; hanya jumlahnya. */
class EmailController extends SaController
{
    public function index(CommsAdminService $s): View
    {
        return view('superadmin.comms.email', [
            'mails' => DB::table('platform_bulk_emails')->orderByDesc('id')->limit(20)->get(),
            'templates' => DB::table('platform_email_templates')->orderBy('kode')->get(),
            'penerima' => $s->ownerRecipients()->count(),
        ]);
    }

    /** SA-10: status kirim per penerima (alamat tersamar, tanpa isi email). */
    public function recipients(Request $r, int $id): View
    {
        $mail = DB::table('platform_bulk_emails')->where('id', $id)->first();
        abort_unless($mail, 404);
        $status = in_array($r->query('status'), ['terkirim', 'gagal'], true) ? $r->query('status') : null;
        $rows = DB::table('platform_bulk_email_recipients')->where('bulk_email_id', $id)
            ->when($status, fn ($q) => $q->where('status', $status))->orderBy('id')->paginate(50)->withQueryString();

        return view('superadmin.comms.email-penerima', [
            'mail' => $mail, 'rows' => $rows, 'status' => $status,
            'ringkas' => DB::table('platform_bulk_email_recipients')->where('bulk_email_id', $id)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'),
        ]);
    }

    public function store(Request $r, CommsAdminService $s): RedirectResponse
    {
        $d = $r->validate(['subjek' => ['required', 'string', 'max:200'], 'isi' => ['required', 'string', 'max:5000']]);

        return $this->act(fn () => $s->createBulkEmail($r->user(), $d['subjek'], $d['isi'], $this->reason($r)), 'Draf email dibuat. Periksa lalu kirim.');
    }

    public function send(Request $r, int $id, CommsAdminService $s): RedirectResponse
    {
        return $this->act(fn () => $s->sendBulkEmail($r->user(), $id, $this->reason($r)), 'Email diantrekan untuk dikirim ke semua Owner aktif.');
    }

    public function updateTemplate(Request $r, string $kode, CommsAdminService $s): RedirectResponse
    {
        $d = $r->validate(['subjek' => ['required', 'string', 'max:200'], 'isi' => ['required', 'string', 'max:5000']]);

        return $this->act(fn () => $s->updateTemplate($r->user(), $kode, $d['subjek'], $d['isi'], $r->boolean('is_active'), $this->reason($r)), 'Templat diperbarui.');
    }
}
