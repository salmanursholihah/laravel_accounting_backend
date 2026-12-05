<?php

namespace App\Services\Ledger\Budgets;

use App\Mail\PlatformBulkMail;
use App\Models\BudgetRequest;
use App\Models\User;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Support\Web\Fmt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Notifikasi email RAB. Dipanggil controller SESUDAH transaksi service selesai, jadi email tidak pernah terkirim untuk
 * keputusan yang dibatalkan. Kegagalan kirim hanya dicatat di log dan tidak menggagalkan alur persetujuan.
 * Mati total lewat config('rab.notifikasi_email') = false.
 *
 *  - menunggu  : kirim ke semua anggota aktif ber-role tahap aktif (kecuali pembuat/pengaju).
 *  - disetujui : kirim ke pembuat dan pengaju (RAB sudah diterapkan ke Anggaran).
 *  - ditolak   : kirim ke pembuat dan pengaju beserta alasan.
 */
class BudgetRequestMailer
{
    public function __construct(private BudgetRequestService $service, private CurrentCompany $current)
    {
    }

    /** Kirim sesuai status RAB saat ini. @return int jumlah email yang diserahkan ke pengirim */
    public function notify(BudgetRequest $req, User $actor): int
    {
        if (! config('rab.notifikasi_email', true)) {
            return 0;
        }

        try {
            $req = $req->fresh() ?? $req;
            $link = route('web.ledger.budget-requests.show', $req->id);
            $perusahaan = (string) ($this->current->company()->nama ?? '');
            $ringkas = "RAB: {$req->nomor} - {$req->judul}\nTahun anggaran: {$req->tahun}\nTotal: " . Fmt::rp($req->total);

            return match ($req->status) {
                BudgetRequest::MENUNGGU => $this->waiting($req, $actor, $perusahaan, $ringkas, $link),
                BudgetRequest::DISETUJUI => $this->toAuthors($req, "RAB {$req->nomor} disetujui final",
                    "RAB berikut sudah disetujui dan diterapkan ke menu Anggaran.\n\n{$ringkas}\n\nBuka: {$link}", $perusahaan),
                BudgetRequest::DITOLAK => $this->toAuthors($req, "RAB {$req->nomor} ditolak",
                    "RAB berikut ditolak oleh {$actor->name}.\nAlasan: {$req->alasan_tolak}\n\n{$ringkas}\n\nAnda dapat mengubahnya lalu mengajukan ulang: {$link}", $perusahaan),
                default => 0,
            };
        } catch (Throwable $e) {
            Log::warning('Notifikasi email RAB gagal: ' . $e::class);

            return 0;
        }
    }

    private function waiting(BudgetRequest $req, User $actor, string $perusahaan, string $ringkas, string $link): int
    {
        $step = $this->service->activeStep($req);
        if (! $step) {
            return 0;
        }
        $authors = array_filter([(int) $req->created_by, (int) $req->diajukan_oleh]);
        $penerima = DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')->join('users as u', 'u.id', '=', 'cu.user_id')
            ->where('cu.company_id', $this->current->id())->where('cu.status', 'active')->where('r.nama', $step->role_nama)
            ->whereNotIn('u.id', $authors ?: [0])->whereNotNull('u.email')->get(['u.name', 'u.email']);

        $akhir = ! $req->approvals()->where('ronde', $req->ronde)->where('urutan', '>', $step->urutan)->where('status', 'menunggu')->exists();
        $subjek = "RAB {$req->nomor} menunggu persetujuan {$step->label}";
        $isi = "Ada pengajuan anggaran yang menunggu keputusan Anda sebagai {$step->label}" . ($akhir ? ' (persetujuan final).' : '.') . "\nDiajukan oleh {$actor->name}.\n\n{$ringkas}\n\nBuka dan putuskan: {$link}";

        $n = 0;
        foreach ($penerima as $p) {
            Mail::to($p->email, $p->name)->send(new PlatformBulkMail($subjek, $isi, null, null, "Email otomatis dari {$perusahaan}."));
            $n++;
        }

        return $n;
    }

    private function toAuthors(BudgetRequest $req, string $subjek, string $isi, string $perusahaan): int
    {
        $ids = array_values(array_unique(array_filter([(int) $req->created_by, (int) $req->diajukan_oleh])));
        $n = 0;
        foreach (DB::table('users')->whereIn('id', $ids)->whereNotNull('email')->get(['name', 'email']) as $u) {
            Mail::to($u->email, $u->name)->send(new PlatformBulkMail($subjek, $isi, null, null, "Email otomatis dari {$perusahaan}."));
            $n++;
        }

        return $n;
    }
}
