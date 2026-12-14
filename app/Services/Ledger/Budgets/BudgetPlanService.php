<?php

namespace App\Services\Ledger\Budgets;

use App\Http\Controllers\Web\Ledger\BudgetController;
use App\Models\Account;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\Division;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * RAB Tahunan berbasis item (mengikuti format Excel RAB): kategori, item, spesifikasi, volume x harga, bulan rencana (opsional),
 * kode akun (diisi Akuntan/Owner), cadangan tak terduga (persen), per divisi dan tahun anggaran.
 *
 * Dokumennya sama dengan RAB lain (tabel budget_requests, jenis = 'tahunan'), jadi alur ajukan, setujui, tolak, tarik, lampiran,
 * email, dan nomor dokumen dikerjakan BudgetRequestService. Service ini hanya mengurus isi dokumennya.
 * RAB Tahunan TIDAK menulis ke menu Anggaran; ia menjadi acuan RAB Bulanan (tahap 2).
 */
class BudgetPlanService
{
    public const DOC = BudgetRequestService::DOC;

    /** Pilihan jenis pengeluaran per item RAB. */
    public const JENIS_PENGELUARAN = ['Rutin', 'Tidak rutin'];

    /** Kategori bawaan (saran isian). Kategori lain tetap bisa diketik; yang pernah dipakai perusahaan ikut muncul di daftar. */
    public const KATEGORI_BAWAAN = [
        'Hardware', 'Peripheral', 'Software / Lisensi', 'Jaringan & Internet', 'Maintenance', 'Kursus / Pelatihan',
        'ATK & Perlengkapan Kantor', 'Perjalanan Dinas', 'Konsumsi & Rapat', 'Listrik, Air & Utilitas', 'Sewa',
        'Promosi & Pemasaran', 'Legal & Perizinan', 'Lain-lain',
    ];

    public function __construct(
        private AuditLogger $audit,
        private BudgetRequestService $workflow,
        private CurrentCompany $current,
    ) {
    }

    // ------------------------------------------------------------------ Divisi pengguna

    /** Divisi anggota ini di perusahaan aktif, atau null (lintas divisi / belum ditautkan). */
    public function divisionOf(User $user): ?int
    {
        $v = DB::table('company_users')->where('company_id', $this->current->id())->where('user_id', (int) $user->getKey())
            ->where('status', 'active')->value('division_id');

        return $v === null ? null : (int) $v;
    }

    /** Role yang boleh memilih divisi mana pun (config/rab.php). Role lain terkunci ke divisinya sendiri. */
    public function mayChooseDivision(User $user): bool
    {
        return in_array($this->workflow->roleNameOf($user), (array) config('rab.tahunan.lintas_divisi', []), true);
    }

    /** Role yang boleh mengisi kode akun (kolom abu-abu di Excel). */
    public function mayAssignAccounts(User $user): bool
    {
        return in_array($this->workflow->roleNameOf($user), (array) config('rab.tahunan.pengisi_akun', []), true);
    }

    /** @return array<int,string> id divisi => "KODE - Nama" yang boleh dipilih pengguna ini. */
    public function divisionOptions(User $user): array
    {
        $q = Division::query()->where('is_aktif', true)->orderBy('kode');
        if (! $this->mayChooseDivision($user)) {
            $own = $this->divisionOf($user);
            $q->where('id', $own ?? 0);
        }

        return $q->get()->mapWithKeys(fn (Division $d) => [$d->id => "{$d->kode} - {$d->nama}"])->all();
    }

    /** @return array<int,string> id akun => "kode - nama": akun laba rugi aktif yang bukan induk. */
    public function accountOptions(): array
    {
        return Account::query()->where('is_header', false)->where('is_aktif', true)->whereIn('tipe', BudgetController::TIPE_AKUN)->orderBy('kode')->get()
            ->mapWithKeys(fn (Account $a) => [$a->id => "{$a->kode} - {$a->nama}"])->all();
    }

    /** @return list<string> kategori bawaan + yang pernah dipakai perusahaan ini (saran isian), urut abjad. */
    public function categorySuggestions(): array
    {
        $dipakai = BudgetRequestItem::query()->select('kategori')->distinct()->orderBy('kategori')->limit(100)->pluck('kategori')->all();
        $semua = array_values(array_unique(array_merge(self::KATEGORI_BAWAAN, $dipakai)));
        sort($semua, SORT_NATURAL | SORT_FLAG_CASE);

        return $semua;
    }

    /**
     * Jenis pengeluaran harus Rutin / Tidak rutin (tanpa pedulikan huruf besar). Nilai lama di luar pilihan itu (data sebelum pilihan ada)
     * boleh dibiarkan apa adanya selama tidak diubah. @throws DomainException
     */
    private function jenisPengeluaran(?string $v, ?string $lama, string $label): ?string
    {
        $v = $this->blankToNull($v);
        if ($v === null) {
            return null;
        }
        foreach (self::JENIS_PENGELUARAN as $ok) {
            if (mb_strtolower($v) === mb_strtolower($ok)) {
                return $ok;
            }
        }
        if ($lama !== null && $v === $lama) {
            return $v;
        }

        throw new DomainException("{$label}: jenis pengeluaran harus Rutin atau Tidak rutin.");
    }

    // ------------------------------------------------------------------ Draft

    /**
     * @param array{judul?:?string,tahun:int|string,division_id?:int|string|null,keterangan?:?string,cadangan_persen?:int|string|null,items:array<int,array>} $d
     *
     * @throws DomainException
     */
    public function create(array $d, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($d, $user) {
            $division = $this->resolveDivision($d, $user, null);
            app(BudgetDeadlineService::class)->assertOpen($user, (int) $division->id, (int) $d['tahun']); // B31: staf terkunci setelah deadline
            $persen = $this->persen($d['cadangan_persen'] ?? 0);
            $items = $this->normalizeItems($d['items'] ?? [], $this->mayAssignAccounts($user), []);
            [, , $grand] = $this->totals($items, $persen);
            $tahun = (int) $d['tahun'];

            $req = BudgetRequest::create([
                'jenis' => BudgetRequest::TAHUNAN, 'division_id' => $division->id,
                'judul' => $this->judul($d['judul'] ?? null, $tahun, $division), 'tahun' => $tahun,
                'keterangan' => $this->blankToNull($d['keterangan'] ?? null), 'cadangan_persen' => $persen,
                'status' => BudgetRequest::DRAFT, 'total' => $grand, 'ronde' => 0,
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            $this->writeItems($req, $items, []);
            $this->audit->log(self::DOC, (int) $req->id, 'create', null, ['jenis' => 'tahunan', 'divisi' => $division->kode, 'tahun' => $tahun, 'total' => $grand, 'item' => count($items)], null, null, (int) $user->getKey());

            return $req;
        });
    }

    /** Ubah draft atau RAB Tahunan yang ditolak (jadi draft lagi). Kode akun yang sudah diisi tetap terjaga bila pengubah bukan pengisi akun. @throws DomainException */
    public function update(int $id, array $d, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            $this->assertPlan($req);
            $review = app(BudgetPlanReview::class);
            if ($review->mayReview($req, $user)) { // B31: reviewer (Review Admin) mengubah isi RAB tanpa menarik pengajuan
                return $review->apply($req, $d, $user);
            }
            $this->workflow->assertManager($req, $user);
            if (! $req->isEditable()) {
                throw new DomainException($req->status === BudgetRequest::MENUNGGU
                    ? 'RAB Tahunan sedang menunggu persetujuan. Tarik pengajuan dulu bila ingin mengubahnya.'
                    : 'RAB Tahunan yang sudah disetujui tidak bisa diubah. Buat revisi bila ada yang perlu diperbaiki.');
            }

            if ($req->revisi_dari_id) { // revisi tetap pada divisi dan tahun RAB yang direvisi
                $d['tahun'] = $req->tahun;
                $d['division_id'] = $req->division_id;
            }
            $division = $this->resolveDivision($d, $user, $req);
            if ($req->revisi_dari_id && (int) $division->id !== (int) $req->division_id) {
                throw new DomainException('Revisi harus tetap pada divisi RAB yang direvisi.');
            }
            app(BudgetDeadlineService::class)->assertOpen($user, (int) $division->id, (int) $d['tahun']); // B31: staf terkunci setelah deadline
            $persen = $this->persen($d['cadangan_persen'] ?? 0);
            $existing = BudgetRequestItem::query()->where('budget_request_id', $req->id)->get()->keyBy('id')->all();
            $items = $this->normalizeItems($d['items'] ?? [], $this->mayAssignAccounts($user), $existing);
            [, , $grand] = $this->totals($items, $persen);
            $tahun = (int) $d['tahun'];
            $before = ['tahun' => $req->tahun, 'total' => $req->total, 'status' => $req->status];

            $req->forceFill([
                'division_id' => $division->id, 'judul' => $this->judul($d['judul'] ?? null, $tahun, $division, (int) $req->revisi_ke), 'tahun' => $tahun,
                'keterangan' => $this->blankToNull($d['keterangan'] ?? null), 'cadangan_persen' => $persen,
                'status' => BudgetRequest::DRAFT, 'alasan_tolak' => null, 'total' => $grand, 'updated_by' => $user->getKey(),
            ])->save();
            $this->writeItems($req, $items, $existing);
            $konflik = $this->revisionConflicts($req); // item yang sudah dipakai RAB Bulanan tidak boleh dihapus/diubah; melempar = seluruh perubahan dibatalkan
            if ($konflik !== []) {
                throw new DomainException($konflik[0]);
            }
            $this->audit->log(self::DOC, $id, 'update', $before, ['tahun' => $tahun, 'total' => $grand, 'item' => count($items)], null, null, (int) $user->getKey());

            return $req;
        });
    }

    // ------------------------------------------------------------------ Kode akun (Akuntan / Owner)

    /** Boleh mengisi kode akun sekarang? Penyetuju yang sedang bergiliran (bukan pembuat/pengaju), atau pembuat/Owner saat draft atau ditolak. */
    public function canAssign(BudgetRequest $req, User $user): bool
    {
        if (! in_array($req->jenis, [BudgetRequest::TAHUNAN, BudgetRequest::BULANAN], true) || ! $this->mayAssignAccounts($user)) {
            return false;
        }
        if ($req->status === BudgetRequest::MENUNGGU) {
            $step = $this->workflow->activeStep($req);

            return $step !== null && $step->role_nama === $this->workflow->roleNameOf($user) && ! $this->workflow->isAuthor($req, $user);
        }

        return $req->isEditable() && $this->workflow->isManager($req, $user);
    }

    /**
     * Isi kode akun (dan jenis pengeluaran) per item. @param array<int,array{id:int|string,account_id:int|string|null,jenis_pengeluaran?:?string}> $rows
     *
     * @throws DomainException
     */
    public function assignAccounts(int $id, array $rows, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($id, $rows, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            if (! in_array($req->jenis, [BudgetRequest::TAHUNAN, BudgetRequest::BULANAN], true)) {
                throw new DomainException('Kode akun hanya diisi pada RAB Tahunan atau RAB Bulanan.');
            }
            if (! $this->mayAssignAccounts($user)) {
                throw new DomainException('Hanya Akuntan atau Owner yang boleh mengisi kode akun.');
            }
            if (! $this->canAssign($req, $user)) {
                throw new DomainException($req->status === BudgetRequest::DISETUJUI
                    ? 'RAB Tahunan yang sudah disetujui tidak bisa diubah.'
                    : 'Kode akun hanya bisa diisi penyetuju yang sedang bergiliran, atau pembuat saat draft.');
            }

            $items = BudgetRequestItem::query()->where('budget_request_id', $req->id)->lockForUpdate()->get()->keyBy('id');
            $ids = array_values(array_unique(array_filter(array_map(fn ($r) => (int) ($r['account_id'] ?? 0), $rows))));
            $valid = $this->validAccountIds($ids);

            $diubah = 0;
            foreach ($rows as $r) {
                $item = $items->get((int) ($r['id'] ?? 0));
                if (! $item) {
                    throw new DomainException('Ada item yang bukan bagian dari RAB ini.');
                }
                $akun = (int) ($r['account_id'] ?? 0);
                if ($akun !== 0 && ! in_array($akun, $valid, true)) {
                    throw new DomainException("Item \"{$item->uraian}\": akun harus akun laba rugi (pendapatan, HPP, beban) yang aktif dan bukan akun induk.");
                }
                $item->forceFill(['account_id' => $akun ?: null, 'jenis_pengeluaran' => $this->jenisPengeluaran($r['jenis_pengeluaran'] ?? null, $item->jenis_pengeluaran, "Item \"{$item->uraian}\"")])->save();
                $diubah++;
            }
            $this->audit->log(self::DOC, $id, 'assign_accounts', null, ['item' => $diubah, 'ronde' => $req->ronde], null, null, (int) $user->getKey());

            return $req;
        });
    }

    // ------------------------------------------------------------------ Revisi (item terkunci)

    /**
     * Pelanggaran kunci pada revisi: item RAB lama yang sedang dipakai RAB Bulanan (menunggu atau disetujui) harus tetap ada di revisi
     * dengan uraian, volume, harga satuan, dan kode akun yang sama. Kosong bila aman (atau bukan revisi).
     *
     * @return list<string>
     */
    public function revisionConflicts(BudgetRequest $rev): array
    {
        if (! $rev->revisi_dari_id) {
            return [];
        }
        $old = BudgetRequestItem::query()->where('budget_request_id', $rev->revisi_dari_id)->get()->keyBy('id');
        if ($old->isEmpty()) {
            return [];
        }
        $claimed = BudgetRequestItem::query()->whereIn('claim_item_id', $old->keys()->all())->pluck('claim_item_id')->map(fn ($v) => (int) $v)->all();
        if ($claimed === []) {
            return [];
        }
        $new = BudgetRequestItem::query()->where('budget_request_id', $rev->id)->whereIn('sumber_item_id', $claimed)->get()->keyBy('sumber_item_id');

        $out = [];
        foreach ($claimed as $oid) {
            $o = $old->get($oid);
            $n = $new->get($oid);
            if (! $n) {
                $out[] = "Item \"{$o->uraian}\" sudah dipakai RAB Bulanan dan tidak boleh dihapus dari revisi.";

                continue;
            }
            if ($n->uraian !== $o->uraian || bccomp((string) $n->volume, (string) $o->volume, 4) !== 0
                || bccomp((string) $n->harga_satuan, (string) $o->harga_satuan, 4) !== 0 || (int) $n->account_id !== (int) $o->account_id) {
                $out[] = "Item \"{$o->uraian}\" sudah dipakai RAB Bulanan: uraian, volume, harga satuan, dan kode akun tidak boleh diubah di revisi.";
            }
        }

        return $out;
    }

    /** @return array<int,array{bulan:?int,nomor:?string,status:string}> id item revisi => RAB Bulanan yang memakai item aslinya. */
    public function lockedItems(BudgetRequest $rev): array
    {
        if (! $rev->revisi_dari_id) {
            return [];
        }
        $rows = DB::table('budget_request_items as n')
            ->join('budget_request_items as c', 'c.claim_item_id', '=', 'n.sumber_item_id')
            ->join('budget_requests as r', 'r.id', '=', 'c.budget_request_id')
            ->where('n.budget_request_id', $rev->id)->where('r.company_id', $rev->company_id)
            ->get(['n.id as nid', 'r.bulan', 'r.nomor', 'r.status']);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->nid] = ['bulan' => $r->bulan === null ? null : (int) $r->bulan, 'nomor' => $r->nomor, 'status' => (string) $r->status];
        }

        return $out;
    }

    /** Boleh menyusun RAB untuk divisi ini? Role lintas divisi, atau anggota divisi itu sendiri. */
    public function maySusunFor(User $user, int $divisionId): bool
    {
        return $this->mayChooseDivision($user) || $this->divisionOf($user) === $divisionId;
    }

    /** @return array{ke:int,dari:?BudgetRequest,oleh:?BudgetRequest,berjalan:?BudgetRequest,bisa:bool,terkunci:array<int,array>} */
    private function revisionInfo(BudgetRequest $req, User $user): array
    {
        $info = ['ke' => (int) $req->revisi_ke, 'dari' => null, 'oleh' => null, 'berjalan' => null, 'bisa' => false, 'terkunci' => []];
        if ($req->jenis !== BudgetRequest::TAHUNAN) {
            return $info;
        }
        if ($req->revisi_dari_id) {
            $info['dari'] = BudgetRequest::query()->find($req->revisi_dari_id);
            $info['terkunci'] = $this->lockedItems($req);
        }
        if ($req->digantikan_oleh_id) {
            $info['oleh'] = BudgetRequest::query()->find($req->digantikan_oleh_id);
        }
        if ($req->status === BudgetRequest::DISETUJUI && ! $req->isSuperseded()) {
            $info['berjalan'] = BudgetRequest::query()->where('revisi_dari_id', $req->id)->first();
            $info['bisa'] = $info['berjalan'] === null && $req->division_id && $this->maySusunFor($user, (int) $req->division_id);
        }

        return $info;
    }

    // ------------------------------------------------------------------ Baca / tampilan

    /**
     * Item dikelompokkan per kategori (urutan kemunculan, diberi huruf A, B, ...) beserta subtotal, cadangan, dan total.
     *
     * @return array{groups:list<array{huruf:string,kategori:string,items:list<BudgetRequestItem>,subtotal:string}>,total:string,cadangan:string,persen:string,grand:string,tanpa_akun:int}
     */
    public function summary(BudgetRequest $req): array
    {
        $groups = [];
        $tanpa = 0;
        foreach ($req->items as $it) {
            $k = $it->kategori;
            if (! isset($groups[$k])) {
                $groups[$k] = ['huruf' => self::huruf(count($groups)), 'kategori' => $k, 'items' => [], 'subtotal' => '0.0000'];
            }
            $groups[$k]['items'][] = $it;
            $groups[$k]['subtotal'] = bcadd($groups[$k]['subtotal'], (string) $it->jumlah, 4);
            if ($it->account_id === null) {
                $tanpa++;
            }
        }
        $total = array_reduce($groups, fn (string $c, array $g) => bcadd($c, $g['subtotal'], 4), '0.0000');
        $persen = bcadd((string) $req->cadangan_persen, '0', 4);
        $cad = bcdiv(bcmul($total, $persen, 4), '100', 4);

        return ['groups' => array_values($groups), 'total' => $total, 'cadangan' => $cad, 'persen' => $persen, 'grand' => bcadd($total, $cad, 4), 'tanpa_akun' => $tanpa];
    }

    /** Data tambahan untuk halaman detail RAB Tahunan. */
    public function showData(BudgetRequest $req, User $user): array
    {
        $division = $req->division_id ? Division::query()->find($req->division_id) : null;
        $bisaIsi = $this->canAssign($req, $user);
        $acuan = $req->rab_tahunan_id ? BudgetRequest::query()->find($req->rab_tahunan_id) : null;

        return [
            'ringkasan' => $this->summary($req), 'divisi' => $division ? "{$division->kode} - {$division->nama}" : '—', 'acuan' => $acuan,
            'bisaReview' => app(BudgetPlanReview::class)->mayReview($req, $user), 'bisaIsiAkun' => $bisaIsi, 'akunOpsi' => $bisaIsi ? $this->accountOptions() : [], 'revisi' => $this->revisionInfo($req, $user),
            'akun' => Account::query()->whereIn('id', $req->items->pluck('account_id')->filter()->all())->get()->keyBy('id'),
        ];
    }

    /** Baris awal untuk form ubah. @return list<array<string,mixed>> */
    public function formRows(BudgetRequest $req): array
    {
        $kunci = $this->lockedItems($req);

        return $req->items->map(fn (BudgetRequestItem $i) => [
            'terkunci' => isset($kunci[(int) $i->id]) ? '1' : '',
            'id' => $i->id, 'kategori' => $i->kategori, 'account_id' => $i->account_id, 'jenis_pengeluaran' => $i->jenis_pengeluaran,
            'uraian' => $i->uraian, 'spesifikasi' => $i->spesifikasi, 'volume' => $this->trim((string) $i->volume), 'satuan' => $i->satuan,
            'harga_satuan' => $this->trim((string) $i->harga_satuan), 'bulan_rencana' => $i->bulan_rencana, 'sumber_harga' => $i->sumber_harga,
            'is_online' => $i->is_online ? '1' : '',
        ])->all();
    }

    public static function huruf(int $i): string
    {
        $s = '';
        $n = $i + 1;
        while ($n > 0) {
            $m = ($n - 1) % 26;
            $s = chr(65 + $m) . $s;
            $n = intdiv($n - 1, 26);
        }

        return $s;
    }

    // ------------------------------------------------------------------ Internal

    private function assertPlan(BudgetRequest $req): void
    {
        if ($req->jenis !== BudgetRequest::TAHUNAN) {
            throw new DomainException('Dokumen ini bukan RAB Tahunan.');
        }
    }

    /** @throws DomainException */
    public function resolveDivision(array $d, User $user, ?BudgetRequest $existing): Division
    {
        $own = $this->divisionOf($user);
        if ($this->mayChooseDivision($user)) {
            $id = (int) ($d['division_id'] ?? ($existing?->division_id ?? $own ?? 0));
        } else {
            if ($own === null) {
                throw new DomainException('Akun Anda belum ditautkan ke divisi. Minta Admin menautkannya di Pengaturan > Divisi.');
            }
            $id = $own;
        }
        $division = Division::query()->where('id', $id)->where('is_aktif', true)->first();
        if (! $division) {
            throw new DomainException('Pilih divisi yang aktif.');
        }

        return $division;
    }

    private function judul(?string $judul, int $tahun, Division $division, int $revisi = 0): string
    {
        $judul = trim((string) $judul);

        return $judul !== '' ? mb_substr($judul, 0, 150) : mb_substr("RAB Tahunan {$tahun} - {$division->nama}" . ($revisi > 0 ? " (Revisi {$revisi})" : ''), 0, 150);
    }

    /** @throws DomainException */
    private function persen(mixed $v): string
    {
        $v = str_replace(',', '.', trim((string) $v));
        $v = $v === '' ? '0' : $v;
        if (! preg_match('/^\d{1,3}(\.\d{1,4})?$/', $v) || bccomp($v, '100', 4) > 0) {
            throw new DomainException('Persen cadangan harus angka 0 sampai 100.');
        }

        return bcadd($v, '0', 4);
    }

    /** @throws DomainException */
    public function num(mixed $v, string $label, bool $positif): string
    {
        $v = str_replace(',', '.', trim((string) $v));
        if (! preg_match('/^\d{1,15}(\.\d{1,4})?$/', $v)) {
            throw new DomainException("{$label} harus angka tanpa pemisah ribuan (contoh 1500000 atau 2.5).");
        }
        $v = bcadd($v, '0', 4);
        if ($positif && bccomp($v, '0', 4) <= 0) {
            throw new DomainException("{$label} harus lebih dari 0.");
        }

        return $v;
    }

    /** @param list<int> $ids @return list<int> */
    private function validAccountIds(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Account::query()->whereIn('id', $ids)->where('is_header', false)->where('is_aktif', true)
            ->whereIn('tipe', BudgetController::TIPE_AKUN)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    /**
     * @param array<int,array> $items
     * @param array<int,BudgetRequestItem> $existing item yang sudah ada (id => model); dipakai menjaga kode akun bila pengubah bukan pengisi akun
     *
     * @return list<array<string,mixed>>
     *
     * @throws DomainException
     */
    public function normalizeItems(array $items, bool $canAssign, array $existing): array
    {
        $items = array_values($items);
        if ($items === []) {
            throw new DomainException('RAB Tahunan minimal punya satu item.');
        }
        $valid = $canAssign ? $this->validAccountIds(array_values(array_unique(array_filter(array_map(fn ($i) => (int) ($i['account_id'] ?? 0), $items))))) : [];

        $out = [];
        foreach ($items as $i => $it) {
            $n = $i + 1;
            $kategori = trim((string) ($it['kategori'] ?? ''));
            $uraian = trim((string) ($it['uraian'] ?? ''));
            if ($kategori === '' || mb_strlen($kategori) > 100) {
                throw new DomainException("Item {$n}: kategori wajib diisi (maksimal 100 karakter).");
            }
            if ($uraian === '' || mb_strlen($uraian) > 255) {
                throw new DomainException("Item {$n}: uraian wajib diisi (maksimal 255 karakter).");
            }
            $volume = $this->num($it['volume'] ?? '', "Item {$n}: volume", true);
            $harga = $this->num($it['harga_satuan'] ?? '', "Item {$n}: harga satuan", false);
            $bulan = trim((string) ($it['bulan_rencana'] ?? ''));
            if ($bulan !== '' && (! ctype_digit($bulan) || (int) $bulan < 1 || (int) $bulan > 12)) {
                throw new DomainException("Item {$n}: bulan rencana harus 1 sampai 12 atau dikosongkan.");
            }

            $id = (int) ($it['id'] ?? 0);
            $lama = $existing[$id] ?? null;
            if ($canAssign) {
                $akun = (int) ($it['account_id'] ?? 0);
                if ($akun !== 0 && ! in_array($akun, $valid, true)) {
                    throw new DomainException("Item {$n}: akun harus akun laba rugi (pendapatan, HPP, beban) yang aktif dan bukan akun induk.");
                }
                $akunId = $akun ?: null;
                $jenis = $this->jenisPengeluaran($it['jenis_pengeluaran'] ?? null, $lama?->jenis_pengeluaran, "Item {$n}");
            } else {
                $akunId = $lama?->account_id;
                $jenis = $lama?->jenis_pengeluaran;
            }

            $out[] = [
                'id' => $lama ? $id : null, 'kategori' => $kategori, 'account_id' => $akunId, 'jenis_pengeluaran' => $jenis === null ? null : mb_substr($jenis, 0, 100),
                'uraian' => $uraian, 'spesifikasi' => $this->blankToNull(mb_substr((string) ($it['spesifikasi'] ?? ''), 0, 4000)),
                'volume' => $volume, 'satuan' => $this->blankToNull(mb_substr((string) ($it['satuan'] ?? ''), 0, 30)),
                'harga_satuan' => $harga, 'jumlah' => bcmul($volume, $harga, 4), 'bulan_rencana' => $bulan === '' ? null : (int) $bulan,
                'sumber_harga' => $this->blankToNull(mb_substr((string) ($it['sumber_harga'] ?? ''), 0, 500)),
                'is_online' => filter_var($it['is_online'] ?? false, FILTER_VALIDATE_BOOLEAN),
            ];
        }

        return $out;
    }

    /** @param list<array<string,mixed>> $items @return array{0:string,1:string,2:string} subtotal, cadangan, total keseluruhan */
    private function totals(array $items, string $persen): array
    {
        $sub = array_reduce($items, fn (string $c, array $i) => bcadd($c, $i['jumlah'], 4), '0.0000');
        $cad = bcdiv(bcmul($sub, $persen, 4), '100', 4);

        return [$sub, $cad, bcadd($sub, $cad, 4)];
    }

    /** Tulis ulang item: yang punya id lama diperbarui, yang baru dibuat, yang tidak ada lagi dihapus. @param array<int,BudgetRequestItem> $existing */
    public function writeItems(BudgetRequest $req, array $items, array $existing): void
    {
        $keep = [];
        foreach ($items as $i => $it) {
            $id = $it['id'];
            unset($it['id']);
            $it['urut'] = $i + 1;
            if ($id !== null && isset($existing[$id])) {
                $existing[$id]->forceFill($it)->save();
                $keep[] = (int) $id;
            } else {
                $keep[] = (int) BudgetRequestItem::create($it + ['budget_request_id' => $req->id])->id;
            }
        }
        BudgetRequestItem::query()->where('budget_request_id', $req->id)->whereNotIn('id', $keep)->delete();
    }

    private function trim(string $v): string
    {
        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    private function blankToNull(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
