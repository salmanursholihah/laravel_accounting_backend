<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetRequest;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Lampiran RAB. Berkas masuk tabel `files` (nama asli, path, mime, ukuran, SHA-256) dan ditautkan lewat
 * `budget_request_attachments`. Hanya boleh ditambah/dihapus oleh yang boleh mengubah RAB (pembuat atau Owner, saat draft/ditolak),
 * sehingga lampiran ikut "terkunci" bersama RAB begitu diajukan. Melihat dan mengunduh: siapa pun yang boleh membuka RAB di perusahaan itu.
 */
class BudgetRequestAttachmentService
{
    public function __construct(
        private BudgetRequestService $requests,
        private AuditLogger $audit,
        private CurrentCompany $current,
    ) {
    }

    /** @return Collection<int,object> id (file_id), nama, mime, ukuran_byte, created_by, created_at */
    public function list(BudgetRequest $req): Collection
    {
        return DB::table('budget_request_attachments as a')->join('files as f', 'f.id', '=', 'a.file_id')
            ->where('a.budget_request_id', $req->id)->where('a.company_id', $this->current->id())->orderBy('a.id')
            ->get(['f.id', 'f.nama', 'f.mime', 'f.ukuran_byte', 'a.created_by', 'a.created_at']);
    }

    /** @throws DomainException */
    public function add(int $requestId, UploadedFile $file, User $user): object
    {
        $cfg = (array) config('rab.lampiran');
        $ext = strtolower($file->getClientOriginalExtension());
        if (! in_array($ext, $cfg['ekstensi'], true)) {
            throw new DomainException('Jenis berkas tidak diizinkan. Boleh: ' . implode(', ', $cfg['ekstensi']) . '.');
        }
        if ($file->getSize() > $cfg['maks_kb'] * 1024) {
            throw new DomainException("Ukuran berkas maksimal {$cfg['maks_kb']} KB.");
        }

        $disk = Storage::disk($cfg['disk']);
        $companyId = $this->current->id();
        $path = "company_{$companyId}/rab/{$requestId}/" . Str::uuid() . ".{$ext}";
        $stored = false;

        try {
            $row = DB::transaction(function () use ($requestId, $file, $user, $cfg, $disk, $path, $ext, $companyId, &$stored) {
                $req = BudgetRequest::query()->lockForUpdate()->findOrFail($requestId);
                if (! $this->requests->actionsFor($req, $user)['edit']) {
                    throw new DomainException('Lampiran hanya bisa diubah oleh pembuat RAB atau Owner saat RAB masih draft atau ditolak.');
                }
                if ($this->list($req)->count() >= $cfg['maks_berkas']) {
                    throw new DomainException("Maksimal {$cfg['maks_berkas']} lampiran per RAB.");
                }

                $disk->putFileAs(dirname($path), $file, basename($path));
                $stored = true;

                $nama = mb_substr(preg_replace('/[\x00-\x1F\\\\\/]+/u', '_', $file->getClientOriginalName()) ?: "lampiran.{$ext}", 0, 255);
                $fileId = DB::table('files')->insertGetId([
                    'company_id' => $companyId, 'nama' => $nama, 'path' => $path, 'mime' => (string) ($file->getMimeType() ?: 'application/octet-stream'),
                    'ukuran_byte' => (int) $file->getSize(), 'checksum' => hash_file('sha256', $file->getRealPath()),
                    'created_by' => $user->getKey(), 'created_at' => now(),
                ]);
                DB::table('budget_request_attachments')->insert([
                    'company_id' => $companyId, 'budget_request_id' => $req->id, 'file_id' => $fileId, 'created_by' => $user->getKey(), 'created_at' => now(),
                ]);
                $this->audit->log(BudgetRequestService::DOC, (int) $req->id, 'attach', null, ['file_id' => $fileId, 'nama' => $nama], null, null, (int) $user->getKey());

                return (object) ['id' => $fileId, 'nama' => $nama];
            });
        } catch (Throwable $e) {
            if ($stored) {
                $disk->delete($path); // transaksi gagal: jangan tinggalkan berkas yatim
            }
            throw $e;
        }

        return $row;
    }

    /** @throws DomainException */
    public function remove(int $requestId, int $fileId, User $user): void
    {
        $path = DB::transaction(function () use ($requestId, $fileId, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($requestId);
            if (! $this->requests->actionsFor($req, $user)['edit']) {
                throw new DomainException('Lampiran hanya bisa diubah oleh pembuat RAB atau Owner saat RAB masih draft atau ditolak.');
            }
            $f = $this->find($req, $fileId);
            DB::table('budget_request_attachments')->where('budget_request_id', $req->id)->where('file_id', $fileId)->delete();
            DB::table('files')->where('id', $fileId)->where('company_id', $this->current->id())->delete();
            $this->audit->log(BudgetRequestService::DOC, (int) $req->id, 'detach', ['file_id' => $fileId, 'nama' => $f->nama], null, null, null, (int) $user->getKey());

            return $f->path;
        });

        try {
            Storage::disk(config('rab.lampiran.disk'))->delete($path);
        } catch (Throwable) {
            // baris database sudah bersih; sisa berkas fisik tidak mengganggu
        }
    }

    /** @throws \Illuminate\Database\Eloquent\ModelNotFoundException bila RAB atau lampiran bukan milik perusahaan aktif */
    public function download(int $requestId, int $fileId): StreamedResponse
    {
        $req = BudgetRequest::query()->findOrFail($requestId);
        $f = $this->find($req, $fileId);
        $disk = Storage::disk(config('rab.lampiran.disk'));
        abort_unless($disk->exists($f->path), 404, 'Berkas tidak ditemukan di penyimpanan.');

        return $disk->download($f->path, $f->nama, ['Content-Type' => $f->mime, 'X-Content-Type-Options' => 'nosniff']);
    }

    /** Hapus semua lampiran sebuah RAB (dipakai saat draft dihapus). Mengembalikan path berkas untuk dihapus dari disk setelah commit. */
    public static function purgeRows(int $requestId, int $companyId): array
    {
        $rows = DB::table('budget_request_attachments as a')->join('files as f', 'f.id', '=', 'a.file_id')
            ->where('a.budget_request_id', $requestId)->where('a.company_id', $companyId)->get(['f.id', 'f.path']);
        DB::table('budget_request_attachments')->where('budget_request_id', $requestId)->delete();
        if ($rows->isNotEmpty()) {
            DB::table('files')->whereIn('id', $rows->pluck('id'))->where('company_id', $companyId)->delete();
        }

        return $rows->pluck('path')->all();
    }

    private function find(BudgetRequest $req, int $fileId): object
    {
        $f = DB::table('budget_request_attachments as a')->join('files as f', 'f.id', '=', 'a.file_id')
            ->where('a.budget_request_id', $req->id)->where('a.file_id', $fileId)->where('a.company_id', $this->current->id())
            ->first(['f.id', 'f.nama', 'f.path', 'f.mime']);
        if (! $f) {
            throw (new \Illuminate\Database\Eloquent\ModelNotFoundException())->setModel('Lampiran');
        }

        return $f;
    }
}
