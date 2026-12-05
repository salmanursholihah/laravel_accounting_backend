<?php

namespace App\Services\Ledger\Budgets;

use App\Http\Controllers\Web\Ledger\BudgetController;
use App\Models\Account;
use App\Models\Budget;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestApproval as Step;
use App\Models\BudgetRequestItem;
use App\Models\BudgetRequestLine;
use App\Models\User;
use App\Services\Accounting\Numbering\NumberingService;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Pengajuan Anggaran (RAB) dengan persetujuan BERTAHAP (config/rab.php: Akuntan, lalu Owner = final).
 *
 * Alur   : draft -> (ajukan) -> menunggu tahap 1 -> menunggu tahap 2 (final) -> disetujui -> diterapkan ke `budgets`.
 * Tolak  : tahap mana pun boleh menolak (alasan wajib) -> status ditolak; pengaju mengubah lalu mengajukan ulang (ronde baru).
 * Tarik  : pengaju/Owner dapat menarik pengajuan yang masih menunggu -> kembali draft.
 * Aturan : pembuat/pengaju tidak boleh memutuskan pengajuannya sendiri; tahap dilewati sesuai config/rab.php.
 * Penerapan ke `budgets` terjadi di transaksi yang SAMA dengan persetujuan final: gagal menerapkan = persetujuan batal.
 * Tanpa jurnal: anggaran bukan transaksi akuntansi (sama seperti Transfer Anggaran).
 */
class BudgetRequestService
{
    public const DOC = 'budget_request';

    public function __construct(
        private AuditLogger $audit,
        private NumberingService $numbering,
        private CurrentCompany $current,
    ) {
    }

    // ------------------------------------------------------------------ Draft

    /** @param array{judul:string,tahun:int|string,keterangan?:?string,lines:array<int,array>} $d @throws DomainException */
    public function create(array $d, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($d, $user) {
            $lines = $this->normalizeLines($d['lines'] ?? []);

            $req = BudgetRequest::create([
                'judul' => trim((string) $d['judul']), 'tahun' => (int) $d['tahun'], 'keterangan' => $this->blankToNull($d['keterangan'] ?? null),
                'status' => BudgetRequest::DRAFT, 'total' => $this->sum($lines), 'ronde' => 0,
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            $this->writeLines($req, $lines);
            $this->audit->log(self::DOC, (int) $req->id, 'create', null, ['judul' => $req->judul, 'tahun' => $req->tahun, 'total' => $req->total, 'baris' => count($lines)], null, null, (int) $user->getKey());

            return $req;
        });
    }

    /** Ubah draft atau RAB yang ditolak (jadi draft lagi). RAB yang menunggu harus ditarik dulu. @throws DomainException */
    public function update(int $id, array $d, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            if ($req->jenis !== BudgetRequest::RINGKAS) {
                throw new DomainException('Jenis RAB ini diubah lewat menunya sendiri (RAB Tahunan / RAB Bulanan).');
            }
            $this->assertManager($req, $user);
            if (! $req->isEditable()) {
                throw new DomainException($req->status === BudgetRequest::MENUNGGU
                    ? 'RAB sedang menunggu persetujuan. Tarik pengajuan dulu bila ingin mengubahnya.'
                    : 'RAB yang sudah disetujui tidak bisa diubah.');
            }

            $before = ['judul' => $req->judul, 'tahun' => $req->tahun, 'total' => $req->total, 'status' => $req->status];
            $lines = $this->normalizeLines($d['lines'] ?? []);

            $req->forceFill([
                'judul' => trim((string) $d['judul']), 'tahun' => (int) $d['tahun'], 'keterangan' => $this->blankToNull($d['keterangan'] ?? null),
                'status' => BudgetRequest::DRAFT, 'alasan_tolak' => null, 'total' => $this->sum($lines), 'updated_by' => $user->getKey(),
            ])->save();

            BudgetRequestLine::query()->where('budget_request_id', $req->id)->delete();
            $this->writeLines($req, $lines);
            $this->audit->log(self::DOC, $id, 'update', $before, ['judul' => $req->judul, 'tahun' => $req->tahun, 'total' => $req->total, 'baris' => count($lines)], null, null, (int) $user->getKey());

            return $req;
        });
    }

    /** Hanya draft yang belum pernah diajukan (belum bernomor). Lampirannya ikut dihapus. @throws DomainException */
    public function delete(int $id, User $user): void
    {
        $paths = DB::transaction(function () use ($id, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            $this->assertManager($req, $user);
            if ($req->status !== BudgetRequest::DRAFT || (int) $req->ronde > 0) {
                throw new DomainException('Hanya draft yang belum pernah diajukan yang bisa dihapus.');
            }
            $paths = BudgetRequestAttachmentService::purgeRows((int) $req->id, $this->current->id());
            $this->audit->log(self::DOC, $id, 'delete', ['judul' => $req->judul, 'total' => $req->total, 'lampiran' => count($paths)], null, null, null, (int) $user->getKey());
            $req->delete(); // baris ikut terhapus (FK cascade)

            return $paths;
        });

        try {
            \Illuminate\Support\Facades\Storage::disk(config('rab.lampiran.disk', 'local'))->delete($paths);
        } catch (\Throwable) {
            // baris database sudah bersih
        }
    }

    // ------------------------------------------------------------------ Alur persetujuan

    /** @throws DomainException */
    public function submit(int $id, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($id, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            $this->assertManager($req, $user);
            if (! $req->isEditable()) {
                throw new DomainException($req->status === BudgetRequest::MENUNGGU ? 'RAB ini sudah diajukan dan sedang menunggu persetujuan.' : 'RAB ini sudah disetujui.');
            }
            $this->assertSubmittable($req);
            if ($req->jenis === BudgetRequest::TAHUNAN && $req->division_id) { // B31: staf terkunci setelah deadline usulan
                app(BudgetDeadlineService::class)->assertOpen($user, (int) $req->division_id, (int) $req->tahun);
            }

            $ronde = (int) $req->ronde + 1;
            $nomor = $req->nomor ?: $this->numbering->next(self::DOC, now()->toDateString());
            $req->forceFill([
                'nomor' => $nomor, 'ronde' => $ronde, 'status' => BudgetRequest::MENUNGGU, 'alasan_tolak' => null,
                'diajukan_oleh' => $user->getKey(), 'diajukan_pada' => now(), 'diputuskan_pada' => null, 'updated_by' => $user->getKey(),
            ])->save();

            $this->createSteps($req, $user);
            $first = $this->nextWaiting($req, 0);
            $this->audit->log(self::DOC, $id, 'submit', null, ['nomor' => $nomor, 'ronde' => $ronde, 'total' => $req->total], null, null, (int) $user->getKey());

            if ($first === null) { // semua tahap dilewati (mis. Owner mengajukan dan perusahaan belum punya Akuntan)
                $this->finalize($req, $user, 'Tidak ada tahap yang perlu persetujuan.');
            } else {
                $req->forceFill(['langkah_aktif' => $first->urutan])->save();
            }

            return $req;
        });
    }

    /** Setujui tahap aktif. Tahap terakhir (final) langsung menerapkan RAB ke `budgets`. @throws DomainException */
    public function approve(int $id, User $user, ?string $catatan = null): BudgetRequest
    {
        return DB::transaction(function () use ($id, $user, $catatan) {
            [$req, $step] = $this->lockForDecision($id, $user);
            if ($this->stepFillsAccounts($step)) { // B31: tahap Review Admin tidak mengisi kode akun, jadi tidak menuntutnya
                $this->assertPlanReady($req);
            }

            $step->forceFill([
                'status' => Step::DISETUJUI, 'catatan' => $this->blankToNull($catatan), 'keputusan_oleh' => $user->getKey(), 'keputusan_pada' => now(),
            ])->save();
            $this->audit->log(self::DOC, $id, 'approve', null, ['tahap' => $step->label, 'ronde' => $req->ronde], $this->blankToNull($catatan), null, (int) $user->getKey());

            $next = $this->nextWaiting($req, (int) $step->urutan);
            if ($next !== null) {
                $req->forceFill(['langkah_aktif' => $next->urutan, 'updated_by' => $user->getKey()])->save();
            } else {
                $this->finalize($req, $user, $this->blankToNull($catatan));
            }

            return $req;
        });
    }

    /** Tolak di tahap aktif. Alasan wajib. Tahap yang belum diputuskan dibatalkan. @throws DomainException */
    public function reject(int $id, User $user, string $alasan): BudgetRequest
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new DomainException('Alasan penolakan wajib diisi.');
        }

        return DB::transaction(function () use ($id, $user, $alasan) {
            [$req, $step] = $this->lockForDecision($id, $user);

            $step->forceFill(['status' => Step::DITOLAK, 'catatan' => $alasan, 'keputusan_oleh' => $user->getKey(), 'keputusan_pada' => now()])->save();
            Step::query()->where('budget_request_id', $req->id)->where('ronde', $req->ronde)->where('status', Step::MENUNGGU)->update(['status' => Step::BATAL]);
            $this->releaseClaims($req);

            $req->forceFill([
                'status' => BudgetRequest::DITOLAK, 'langkah_aktif' => null, 'alasan_tolak' => $alasan,
                'diputuskan_pada' => now(), 'updated_by' => $user->getKey(),
            ])->save();
            $this->audit->log(self::DOC, $id, 'reject', null, ['tahap' => $step->label, 'ronde' => $req->ronde], $alasan, null, (int) $user->getKey());

            return $req;
        });
    }

    /** Tarik kembali pengajuan yang masih menunggu (pengaju, pembuat, atau Owner). RAB kembali draft. @throws DomainException */
    public function withdraw(int $id, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($id, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            if ($req->status !== BudgetRequest::MENUNGGU) {
                throw new DomainException('Hanya RAB yang sedang menunggu persetujuan yang bisa ditarik.');
            }
            $isSubmitter = (int) $req->diajukan_oleh === (int) $user->getKey();
            if (! $isSubmitter && ! $this->isManager($req, $user)) {
                throw new DomainException('Hanya pengaju, pembuat, atau Owner yang boleh menarik pengajuan ini.');
            }

            Step::query()->where('budget_request_id', $req->id)->where('ronde', $req->ronde)->where('status', Step::MENUNGGU)->update(['status' => Step::BATAL]);
            $this->releaseClaims($req);
            $req->forceFill(['status' => BudgetRequest::DRAFT, 'langkah_aktif' => null, 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'withdraw', null, ['ronde' => $req->ronde], null, null, (int) $user->getKey());

            return $req;
        });
    }

    // ------------------------------------------------------------------ Baca / tampilan

    /** @return Builder<BudgetRequest> $tab: menunggu (menunggu saya) | diajukan (dibuat/diajukan saya) | semua */
    public function listFor(User $user, string $tab, ?string $jenis = null): Builder
    {
        $q = BudgetRequest::query()->orderByDesc('id')->when($jenis !== null, fn ($w) => $w->where('jenis', $jenis));
        $uid = (int) $user->getKey();

        return match ($tab) {
            'menunggu' => $this->scopeWaitingForMe($q, $user),
            'diajukan' => $q->where(fn ($w) => $w->where('created_by', $uid)->orWhere('diajukan_oleh', $uid)),
            default => $q,
        };
    }

    /** Jumlah RAB yang menunggu keputusan pengguna ini (untuk lencana/ringkasan). */
    public function waitingCount(User $user, ?string $jenis = null): int
    {
        return $this->scopeWaitingForMe(BudgetRequest::query()->when($jenis !== null, fn ($w) => $w->where('jenis', $jenis)), $user)->count();
    }

    /** Tahap yang sedang menunggu pada RAB, atau null. */
    public function activeStep(BudgetRequest $req): ?Step
    {
        if ($req->status !== BudgetRequest::MENUNGGU || $req->langkah_aktif === null) {
            return null;
        }

        return Step::query()->where('budget_request_id', $req->id)->where('ronde', $req->ronde)
            ->where('urutan', $req->langkah_aktif)->where('status', Step::MENUNGGU)->first();
    }

    /** @return array{edit:bool,submit:bool,withdraw:bool,delete:bool,decide:bool} Aksi yang boleh dilakukan pengguna pada RAB ini. */
    public function actionsFor(BudgetRequest $req, User $user): array
    {
        $manager = $this->isManager($req, $user);
        $step = $this->activeStep($req);

        return [
            'edit' => $manager && $req->isEditable(),
            'submit' => $manager && $req->isEditable(),
            'withdraw' => $req->status === BudgetRequest::MENUNGGU && ($manager || (int) $req->diajukan_oleh === (int) $user->getKey()),
            'delete' => $manager && $req->status === BudgetRequest::DRAFT && (int) $req->ronde === 0,
            'decide' => $step !== null && $this->mayDecide($req, $step, $user),
        ];
    }

    /** Nama role aktif pengguna di perusahaan aktif, atau null. */
    public function roleNameOf(User|int $user): ?string
    {
        $id = $user instanceof User ? (int) $user->getKey() : $user;
        if ($id <= 0) {
            return null;
        }

        return DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.company_id', $this->current->id())->where('cu.user_id', $id)->where('cu.status', 'active')
            ->value('r.nama');
    }

    // ------------------------------------------------------------------ Internal

    /** Syarat boleh diajukan sesuai jenis dokumen. @throws DomainException */
    private function assertSubmittable(BudgetRequest $req): void
    {
        if (! in_array($req->jenis, [BudgetRequest::TAHUNAN, BudgetRequest::BULANAN], true)) {
            if (! BudgetRequestLine::query()->where('budget_request_id', $req->id)->exists()) {
                throw new DomainException('RAB belum punya baris anggaran.');
            }

            return;
        }

        if (! BudgetRequestItem::query()->where('budget_request_id', $req->id)->exists()) {
            throw new DomainException($req->jenis === BudgetRequest::BULANAN ? 'RAB Bulanan belum punya item.' : 'RAB Tahunan belum punya item.');
        }
        if ($req->jenis === BudgetRequest::BULANAN) {
            $this->assertMonthlySubmittable($req);

            return;
        }
        if (! $req->division_id) {
            throw new DomainException('RAB Tahunan belum punya divisi.');
        }
        if ($req->revisi_dari_id) { // revisi: RAB yang direvisi harus masih berlaku dan item yang sudah dipakai RAB Bulanan tidak boleh berubah
            $lama = BudgetRequest::query()->lockForUpdate()->find($req->revisi_dari_id);
            if (! $lama || $lama->status !== BudgetRequest::DISETUJUI || $lama->isSuperseded()) {
                throw new DomainException('RAB Tahunan yang direvisi sudah tidak berlaku (sudah digantikan atau tidak ditemukan).');
            }
            if ((int) $lama->division_id !== (int) $req->division_id || (int) $lama->tahun !== (int) $req->tahun) {
                throw new DomainException('Revisi harus tetap pada divisi dan tahun anggaran RAB yang direvisi.');
            }
            $konflik = app(BudgetPlanRevision::class)->conflicts($req);
            if ($konflik !== []) {
                throw new DomainException($konflik[0]);
            }
        }
        // Serialkan pengajuan per divisi supaya dua RAB Tahunan tahun yang sama tidak lolos bersamaan.
        DB::table('divisions')->where('id', $req->division_id)->lockForUpdate()->first();
        $bentrok = BudgetRequest::query()->where('jenis', BudgetRequest::TAHUNAN)->where('division_id', $req->division_id)->where('tahun', $req->tahun)
            ->where('id', '!=', $req->id)->whereNull('digantikan_oleh_id')->when($req->revisi_dari_id, fn ($q) => $q->where('id', '!=', $req->revisi_dari_id))
            ->whereIn('status', [BudgetRequest::MENUNGGU, BudgetRequest::DISETUJUI])->first();
        if ($bentrok) {
            throw new DomainException("Divisi ini sudah punya RAB Tahunan {$req->tahun} yang " . ($bentrok->status === BudgetRequest::DISETUJUI ? 'disetujui' : 'sedang menunggu persetujuan') . " ({$bentrok->nomor}).");
        }
    }

    /** RAB Bulanan: acuan harus RAB Tahunan yang masih berlaku; tiap item RAB Tahunan hanya boleh dipakai sekali (dikunci lewat claim_item_id). @throws DomainException */
    private function assertMonthlySubmittable(BudgetRequest $req): void
    {
        // Kunci baris acuan: revisi RAB Tahunan yang sedang final tidak bisa berjalan bersamaan dengan pengajuan ini.
        $acuan = $req->rab_tahunan_id ? BudgetRequest::query()->lockForUpdate()->find($req->rab_tahunan_id) : null;
        if (! $acuan || $acuan->status !== BudgetRequest::DISETUJUI || (int) $acuan->division_id !== (int) $req->division_id) {
            throw new DomainException('RAB Tahunan acuan tidak ditemukan atau belum disetujui.');
        }
        if ($acuan->isSuperseded()) {
            throw new DomainException('RAB Tahunan acuan sudah digantikan revisi. Buka ulang RAB Bulanan ini dan pilih item dari RAB Tahunan yang berlaku.');
        }

        $items = BudgetRequestItem::query()->where('budget_request_id', $req->id)->whereNotNull('plan_item_id')->lockForUpdate()->get();
        foreach ($items as $it) {
            $dipakai = BudgetRequestItem::query()->where('claim_item_id', $it->plan_item_id)->where('budget_request_id', '!=', $req->id)->exists();
            $pesan = "Item \"{$it->uraian}\" sudah diajukan di RAB Bulanan lain dan tidak bisa diajukan lagi.";
            if ($dipakai) {
                throw new DomainException($pesan);
            }
            try {
                $it->forceFill(['claim_item_id' => $it->plan_item_id])->save();
            } catch (QueryException) {
                throw new DomainException($pesan);
            }
        }
    }

    /** Lepas kunci "sekali pakai": dipanggil saat RAB Bulanan ditolak atau ditarik, supaya item bisa diajukan lagi. */
    private function releaseClaims(BudgetRequest $req): void
    {
        if ($req->jenis === BudgetRequest::BULANAN) {
            BudgetRequestItem::query()->where('budget_request_id', $req->id)->whereNotNull('claim_item_id')->update(['claim_item_id' => null]);
        }
    }

    /** RAB Tahunan baru boleh disetujui (tahap mana pun) bila semua item sudah punya kode akun. @throws DomainException */
    private function assertPlanReady(BudgetRequest $req): void
    {
        if (! in_array($req->jenis, [BudgetRequest::TAHUNAN, BudgetRequest::BULANAN], true)) {
            return;
        }
        $kosong = BudgetRequestItem::query()->where('budget_request_id', $req->id)->whereNull('account_id')->count();
        if ($kosong > 0) {
            throw new DomainException("Masih ada {$kosong} item tanpa kode akun. Lengkapi kode akun di halaman RAB sebelum menyetujui.");
        }
    }

    private function scopeWaitingForMe(Builder $q, User $user): Builder
    {
        $role = $this->roleNameOf($user);
        $uid = (int) $user->getKey();
        if ($role === null) {
            return $q->whereRaw('1 = 0');
        }

        return $q->where('status', BudgetRequest::MENUNGGU)
            ->where(fn ($w) => $w->whereNull('created_by')->orWhere('created_by', '!=', $uid))
            ->where(fn ($w) => $w->whereNull('diajukan_oleh')->orWhere('diajukan_oleh', '!=', $uid))
            ->whereExists(function ($s) use ($role) {
                $s->select(DB::raw(1))->from('budget_request_approvals as a')
                    ->whereColumn('a.budget_request_id', 'budget_requests.id')
                    ->whereColumn('a.ronde', 'budget_requests.ronde')
                    ->whereColumn('a.urutan', 'budget_requests.langkah_aktif')
                    ->where('a.status', Step::MENUNGGU)->where('a.role_nama', $role);
            });
    }

    /** Buat baris tahap untuk ronde ini; tentukan mana yang dilewati. */
    private function createSteps(BudgetRequest $req, User $pengaju): void
    {
        $steps = array_values((array) config('rab.steps', []));
        if ($steps === []) {
            throw new DomainException('Alur persetujuan RAB belum dikonfigurasi (config/rab.php).');
        }
        $pengajuRole = $this->roleNameOf($pengaju);
        $steps = array_merge($this->staffSteps($pengajuRole), $steps); // B31: tahap tambahan khusus pengaju staf; kosong untuk Owner/Akuntan/Admin
        $last = count($steps) - 1;

        foreach ($steps as $i => $s) {
            $status = Step::MENUNGGU;
            $catatan = null;
            if ($pengajuRole !== null && $pengajuRole === $s['role']) {
                $status = Step::DILEWATI;
                $catatan = "Diajukan oleh {$s['label']}.";
            } elseif ($i < $last && config('rab.lewati_bila_role_kosong', true) && ! $this->roleHasActiveMember($s['role'])) {
                $status = Step::DILEWATI;
                $catatan = "Tidak ada anggota aktif dengan peran {$s['role']}.";
            }

            Step::create([
                'budget_request_id' => $req->id, 'ronde' => $req->ronde, 'urutan' => $i + 1, 'kode' => $s['kode'], 'label' => $s['label'],
                'role_nama' => $s['role'], 'status' => $status, 'catatan' => $catatan,
            ]);
        }
    }

    /** B31: tahap tambahan (config rab.tahap_staf, yang aktif) bila pengaju staf divisi; array kosong bila pengaju lintas divisi atau tanpa role. @return list<array<string,mixed>> */
    private function staffSteps(?string $pengajuRole): array
    {
        if ($pengajuRole === null || in_array($pengajuRole, (array) config('rab.tahunan.lintas_divisi', []), true)) {
            return [];
        }

        return array_values(array_filter((array) config('rab.tahap_staf', []), fn ($s) => is_array($s) && ($s['aktif'] ?? true)));
    }

    /** Tahap yang berhak mengisi kode akun (Akuntan/Owner) wajib melihat semua item berkode akun sebelum menyetujui; tahap lain (Review Admin) tidak. */
    private function stepFillsAccounts(Step $step): bool
    {
        return in_array($step->role_nama, (array) config('rab.tahunan.pengisi_akun', []), true);
    }

    private function nextWaiting(BudgetRequest $req, int $afterUrutan): ?Step
    {
        return Step::query()->where('budget_request_id', $req->id)->where('ronde', $req->ronde)
            ->where('urutan', '>', $afterUrutan)->where('status', Step::MENUNGGU)->orderBy('urutan')->first();
    }

    /** @return array{0:BudgetRequest,1:Step} @throws DomainException */
    private function lockForDecision(int $id, User $user): array
    {
        $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
        if ($req->status !== BudgetRequest::MENUNGGU) {
            throw new DomainException('RAB ini tidak sedang menunggu persetujuan.');
        }
        $step = Step::query()->where('budget_request_id', $req->id)->where('ronde', $req->ronde)
            ->where('urutan', $req->langkah_aktif)->where('status', Step::MENUNGGU)->lockForUpdate()->first();
        if (! $step) {
            throw new DomainException('Tahap persetujuan aktif tidak ditemukan.');
        }
        if ($this->isAuthor($req, $user)) {
            throw new DomainException('Anda tidak boleh memutuskan RAB yang Anda buat atau ajukan sendiri.');
        }
        if ($this->roleNameOf($user) !== $step->role_nama) {
            throw new DomainException("Tahap ini menunggu persetujuan {$step->label}.");
        }

        return [$req, $step];
    }

    private function mayDecide(BudgetRequest $req, Step $step, User $user): bool
    {
        return ! $this->isAuthor($req, $user) && $this->roleNameOf($user) === $step->role_nama;
    }

    /** Persetujuan final: terapkan ke `budgets`, lalu tutup RAB. Dipanggil di dalam transaksi pemanggil. */
    private function finalize(BudgetRequest $req, User $by, ?string $catatan): void
    {
        if ($req->jenis === BudgetRequest::TAHUNAN) {
            // RAB Tahunan = acuan RAB Bulanan: disetujui final, TIDAK ditulis ke `budgets`.
            $this->assertPlanReady($req);
            $revisi = $req->revisi_dari_id ? app(BudgetPlanRevision::class)->apply($req, $by) : null; // revisi: pindahkan RAB Bulanan, RAB lama jadi arsip
            $req->forceFill(['status' => BudgetRequest::DISETUJUI, 'langkah_aktif' => null, 'diputuskan_pada' => now(), 'updated_by' => $by->getKey()])->save();
            $this->audit->log(self::DOC, (int) $req->id, 'finalize', null, ['jenis' => 'tahunan', 'tahun' => $req->tahun, 'total' => $req->total] + ($revisi === null ? [] : ['revisi_ke' => $req->revisi_ke] + $revisi), $catatan, null, (int) $by->getKey());

            return;
        }

        if ($req->jenis === BudgetRequest::BULANAN) {
            $this->assertPlanReady($req);
            $m = $this->applyMonthly($req, $by);
            $req->forceFill([
                'status' => BudgetRequest::DISETUJUI, 'langkah_aktif' => null, 'diputuskan_pada' => now(), 'diterapkan_pada' => now(), 'updated_by' => $by->getKey(),
            ])->save();
            $this->audit->log(self::DOC, (int) $req->id, 'apply', null, ['jenis' => 'bulanan', 'nama_anggaran' => $m['nama'], 'tahun' => $req->tahun, 'bulan' => $req->bulan, 'akun_baru' => $m['baru'], 'akun_ditambah' => $m['ditambah']], $catatan, null, (int) $by->getKey());

            return;
        }

        $applied = $this->apply($req, $by);
        $req->forceFill([
            'status' => BudgetRequest::DISETUJUI, 'langkah_aktif' => null, 'diputuskan_pada' => now(), 'diterapkan_pada' => now(), 'updated_by' => $by->getKey(),
        ])->save();
        $this->audit->log(self::DOC, (int) $req->id, 'apply', null, ['nama_anggaran' => $req->judul, 'tahun' => $req->tahun, 'baris_baru' => $applied['baru'], 'baris_diperbarui' => $applied['diperbarui']], $catatan, null, (int) $by->getKey());
    }

    /** Nama anggaran RAB Bulanan di menu Anggaran: satu nama per divisi dan tahun, supaya Monitor Anggaran bisa difilter per divisi. */
    public static function monthlyBudgetName(string $namaDivisi, int $tahun): string
    {
        return mb_substr("RAB {$tahun} - {$namaDivisi}", 0, 150);
    }

    /**
     * RAB Bulanan final: jumlah item per akun DITAMBAHKAN ke `budgets` bulan itu (bukan mengganti), karena satu bulan bisa punya beberapa RAB Bulanan.
     * Item "di luar RAB" ikut dihitung. Berjalan di transaksi persetujuan: gagal = persetujuan batal.
     *
     * @return array{nama:string,baru:int,ditambah:int}
     */
    private function applyMonthly(BudgetRequest $req, User $by): array
    {
        $nama = self::monthlyBudgetName((string) DB::table('divisions')->where('id', $req->division_id)->value('nama'), (int) $req->tahun);
        $baru = $ditambah = 0;

        $rows = BudgetRequestItem::query()->where('budget_request_id', $req->id)->selectRaw('account_id, SUM(jumlah) as total')->groupBy('account_id')->orderBy('account_id')->get();
        foreach ($rows as $r) {
            $b = Budget::query()->where('nama', $nama)->where('tahun', $req->tahun)->where('account_id', $r->account_id)->where('periode', $req->bulan)->lockForUpdate()->first();
            if ($b) {
                $b->forceFill(['nominal' => bcadd((string) $b->nominal, (string) $r->total, 4), 'is_aktif' => true, 'updated_by' => $by->getKey()])->save();
                $ditambah++;
            } else {
                Budget::create([
                    'nama' => $nama, 'tahun' => $req->tahun, 'account_id' => $r->account_id, 'periode' => $req->bulan,
                    'nominal' => bcadd((string) $r->total, '0', 4), 'is_aktif' => true, 'created_by' => $req->created_by ?? $by->getKey(), 'updated_by' => $by->getKey(),
                ]);
                $baru++;
            }
        }

        return ['nama' => $nama, 'baru' => $baru, 'ditambah' => $ditambah];
    }

    /**
     * Menulis RAB ke `budgets` (kunci: nama=judul, tahun, akun, periode). Baris yang sudah ada DIGANTI nominalnya (revisi),
     * nilai lamanya disimpan di nominal_sebelumnya sebagai jejak. Baris anggaran yang tidak disebut RAB tidak disentuh.
     *
     * @return array{baru:int,diperbarui:int}
     */
    private function apply(BudgetRequest $req, User $by): array
    {
        $baru = $diperbarui = 0;
        foreach (BudgetRequestLine::query()->where('budget_request_id', $req->id)->orderBy('account_id')->orderBy('periode')->get() as $line) {
            $b = Budget::query()->where('nama', $req->judul)->where('tahun', $req->tahun)
                ->where('account_id', $line->account_id)->where('periode', $line->periode)->lockForUpdate()->first();

            if ($b) {
                $line->forceFill(['nominal_sebelumnya' => $b->nominal])->save();
                $b->forceFill(['nominal' => $line->nominal, 'is_aktif' => true, 'updated_by' => $by->getKey()])->save();
                $diperbarui++;
            } else {
                Budget::create([
                    'nama' => $req->judul, 'tahun' => $req->tahun, 'account_id' => $line->account_id, 'periode' => $line->periode,
                    'nominal' => $line->nominal, 'is_aktif' => true, 'created_by' => $req->created_by ?? $by->getKey(), 'updated_by' => $by->getKey(),
                ]);
                $baru++;
            }
        }

        return ['baru' => $baru, 'diperbarui' => $diperbarui];
    }

    /** @param array<int,array> $lines @return array<int,array{account_id:int,periode:int,nominal:string,catatan:?string}> @throws DomainException */
    private function normalizeLines(array $lines): array
    {
        $lines = array_values($lines);
        if ($lines === []) {
            throw new DomainException('RAB minimal punya satu baris anggaran.');
        }

        $ids = array_values(array_unique(array_map(fn ($l) => (int) ($l['account_id'] ?? 0), $lines)));
        $valid = Account::query()->whereIn('id', $ids)->where('is_header', false)->where('is_aktif', true)
            ->whereIn('tipe', BudgetController::TIPE_AKUN)->pluck('id')->map(fn ($v) => (int) $v)->all();

        $seen = [];
        $out = [];
        foreach ($lines as $i => $l) {
            $n = $i + 1;
            $akun = (int) ($l['account_id'] ?? 0);
            $periode = (int) ($l['periode'] ?? 0);
            if (! in_array($akun, $valid, true)) {
                throw new DomainException("Baris {$n}: akun harus akun laba rugi (pendapatan, HPP, beban) yang aktif dan bukan akun induk.");
            }
            if ($periode < 1 || $periode > 12) {
                throw new DomainException("Baris {$n}: periode (bulan) harus 1 sampai 12.");
            }
            if (isset($seen["{$akun}:{$periode}"])) {
                throw new DomainException("Baris {$n}: akun dan bulan yang sama sudah ada di baris {$seen["{$akun}:{$periode}"]}.");
            }
            $seen["{$akun}:{$periode}"] = $n;
            $out[] = [
                'account_id' => $akun, 'periode' => $periode,
                'nominal' => bcadd((string) ($l['nominal'] ?? '0'), '0', 4), 'catatan' => $this->blankToNull($l['catatan'] ?? null),
            ];
        }

        return $out;
    }

    private function writeLines(BudgetRequest $req, array $lines): void
    {
        foreach ($lines as $l) {
            BudgetRequestLine::create($l + ['budget_request_id' => $req->id]);
        }
    }

    private function sum(array $lines): string
    {
        return array_reduce($lines, fn (string $c, array $l) => bcadd($c, $l['nominal'], 4), '0.0000');
    }

    /** Pembuat atau Owner: boleh mengubah, menghapus, mengajukan. */
    public function isManager(BudgetRequest $req, User $user): bool
    {
        return (int) $req->created_by === (int) $user->getKey() || $this->roleNameOf($user) === 'Owner';
    }

    public function assertManager(BudgetRequest $req, User $user): void
    {
        if (! $this->isManager($req, $user)) {
            throw new DomainException('Hanya pembuat RAB atau Owner yang boleh melakukan ini.');
        }
    }

    /** Pembuat atau pengaju (bisa orang berbeda bila Owner yang mengajukan draft orang lain). */
    public function isAuthor(BudgetRequest $req, User $user): bool
    {
        $uid = (int) $user->getKey();

        return (int) $req->created_by === $uid || (int) $req->diajukan_oleh === $uid;
    }

    private function roleHasActiveMember(string $role): bool
    {
        return DB::table('company_users as cu')->join('roles as r', 'r.id', '=', 'cu.role_id')
            ->where('cu.company_id', $this->current->id())->where('cu.status', 'active')->where('r.nama', $role)->exists();
    }

    private function blankToNull(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
