<?php

namespace App\Services\Ledger\Budgets;

use App\Http\Controllers\Web\Ledger\BudgetController;
use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * RAB Bulanan: realisasi RAB Tahunan per bulan. Isinya (a) item yang dipilih dari RAB Tahunan final divisi (tiap item hanya boleh dipakai SEKALI),
 * dan (b) item "di luar RAB" yang tidak ada di RAB Tahunan. Boleh tidak dibuat sama sekali pada bulan yang tidak butuh barang.
 *
 * Dokumennya sama dengan RAB lain (budget_requests, jenis = 'bulanan'); ajukan, setujui, tolak, tarik, lampiran, email dikerjakan BudgetRequestService.
 * Saat final, jumlah per akun DITAMBAHKAN ke menu Anggaran bulan itu (BudgetRequestService::applyMonthly).
 */
class BudgetMonthlyService
{
    public const DOC = BudgetRequestService::DOC;

    public function __construct(private AuditLogger $audit, private BudgetPlanService $plans, private BudgetRequestService $workflow)
    {
    }

    /** RAB Tahunan yang sudah disetujui untuk divisi dan tahun ini, atau null. */
    public function activePlan(int $divisionId, int $tahun): ?BudgetRequest
    {
        return BudgetRequest::query()->where('jenis', BudgetRequest::TAHUNAN)->where('division_id', $divisionId)
            ->where('tahun', $tahun)->where('status', BudgetRequest::DISETUJUI)->whereNull('digantikan_oleh_id')->first();
    }

    /** @return list<int> tahun anggaran yang punya RAB Tahunan final untuk divisi ini (terbaru dulu). */
    public function yearsFor(int $divisionId): array
    {
        return BudgetRequest::query()->where('jenis', BudgetRequest::TAHUNAN)->where('division_id', $divisionId)
            ->where('status', BudgetRequest::DISETUJUI)->whereNull('digantikan_oleh_id')->orderByDesc('tahun')->pluck('tahun')->map(fn ($v) => (int) $v)->all();
    }

    /** Item RAB Tahunan yang belum dipakai RAB Bulanan mana pun (yang menunggu atau disetujui). @return Collection<int,BudgetRequestItem> */
    public function availableItems(BudgetRequest $plan): Collection
    {
        $items = BudgetRequestItem::query()->where('budget_request_id', $plan->id)->orderBy('urut')->get();
        $dipakai = BudgetRequestItem::query()->whereIn('claim_item_id', $items->pluck('id')->all())->pluck('claim_item_id')->map(fn ($v) => (int) $v)->all();

        return $items->reject(fn (BudgetRequestItem $i) => in_array((int) $i->id, $dipakai, true))->values();
    }

    // ------------------------------------------------------------------ Draft

    /**
     * @param array{division_id?:int|string|null,tahun:int|string,bulan:int|string,keterangan?:?string,plan?:array<int,array>,items?:array<int,array>} $d
     *
     * @throws DomainException
     */
    public function create(array $d, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($d, $user) {
            $division = $this->plans->resolveDivision($d, $user, null);
            $tahun = (int) ($d['tahun'] ?? 0);
            $bulan = $this->bulan($d['bulan'] ?? 0);
            $plan = $this->activePlan((int) $division->id, $tahun);
            if (! $plan) {
                throw new DomainException("Divisi {$division->nama} belum punya RAB Tahunan {$tahun} yang disetujui. RAB Bulanan mengacu ke RAB Tahunan.");
            }

            $rows = $this->rows($d, $user, $plan, []);
            $total = $this->sum($rows);
            $req = BudgetRequest::create([
                'jenis' => BudgetRequest::BULANAN, 'division_id' => $division->id, 'rab_tahunan_id' => $plan->id,
                'judul' => $this->judul($bulan, $tahun, $division->nama), 'tahun' => $tahun, 'bulan' => $bulan,
                'keterangan' => $this->blankToNull($d['keterangan'] ?? null), 'cadangan_persen' => 0,
                'status' => BudgetRequest::DRAFT, 'total' => $total, 'ronde' => 0,
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            $this->plans->writeItems($req, $rows, []);
            $this->audit->log(self::DOC, (int) $req->id, 'create', null, ['jenis' => 'bulanan', 'divisi' => $division->kode, 'tahun' => $tahun, 'bulan' => $bulan, 'total' => $total, 'item' => count($rows)], null, null, (int) $user->getKey());

            return $req;
        });
    }

    /** Ubah draft atau RAB Bulanan yang ditolak. Divisi dan tahun tetap; bulan dan isi boleh berubah. @throws DomainException */
    public function update(int $id, array $d, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($id, $d, $user) {
            $req = BudgetRequest::query()->lockForUpdate()->findOrFail($id);
            if ($req->jenis !== BudgetRequest::BULANAN) {
                throw new DomainException('Dokumen ini bukan RAB Bulanan.');
            }
            $this->workflow->assertManager($req, $user);
            if (! $req->isEditable()) {
                throw new DomainException($req->status === BudgetRequest::MENUNGGU
                    ? 'RAB Bulanan sedang menunggu persetujuan. Tarik pengajuan dulu bila ingin mengubahnya.'
                    : 'RAB Bulanan yang sudah disetujui tidak bisa diubah.');
            }
            $plan = BudgetRequest::query()->find($req->rab_tahunan_id);
            if (! $plan || $plan->status !== BudgetRequest::DISETUJUI) {
                throw new DomainException('RAB Tahunan acuan tidak ditemukan atau belum disetujui.');
            }

            $bulan = $this->bulan($d['bulan'] ?? $req->bulan);
            $existing = BudgetRequestItem::query()->where('budget_request_id', $req->id)->where('di_luar_rab', true)->get()->keyBy('id')->all();
            $rows = $this->rows($d, $user, $plan, $existing);
            $total = $this->sum($rows);
            $before = ['bulan' => $req->bulan, 'total' => $req->total, 'status' => $req->status];
            $nama = (string) DB::table('divisions')->where('id', $req->division_id)->value('nama');

            $req->forceFill([
                'judul' => $this->judul($bulan, (int) $req->tahun, $nama), 'bulan' => $bulan, 'keterangan' => $this->blankToNull($d['keterangan'] ?? null),
                'status' => BudgetRequest::DRAFT, 'alasan_tolak' => null, 'total' => $total, 'updated_by' => $user->getKey(),
            ])->save();
            $this->plans->writeItems($req, $rows, $existing);
            $this->audit->log(self::DOC, $id, 'update', $before, ['bulan' => $bulan, 'total' => $total, 'item' => count($rows)], null, null, (int) $user->getKey());

            return $req;
        });
    }

    /** Baris awal form ubah: item di luar RAB yang sudah tersimpan. @return list<array<string,mixed>> */
    public function extraRows(BudgetRequest $req): array
    {
        return $req->items->where('di_luar_rab', true)->map(fn (BudgetRequestItem $i) => [
            'id' => $i->id, 'kategori' => $i->kategori, 'account_id' => $i->account_id, 'jenis_pengeluaran' => $i->jenis_pengeluaran,
            'uraian' => $i->uraian, 'spesifikasi' => $i->spesifikasi, 'volume' => $this->plain((string) $i->volume), 'satuan' => $i->satuan,
            'harga_satuan' => $this->plain((string) $i->harga_satuan), 'sumber_harga' => $i->sumber_harga, 'is_online' => $i->is_online ? '1' : '',
        ])->values()->all();
    }

    /** Pilihan awal item RAB Tahunan pada form ubah: plan_item_id => [volume, harga_satuan]. @return array<int,array{volume:string,harga_satuan:string}> */
    public function chosenPlanItems(BudgetRequest $req): array
    {
        $out = [];
        foreach ($req->items->whereNotNull('plan_item_id') as $i) {
            $out[(int) $i->plan_item_id] = ['volume' => $this->plain((string) $i->volume), 'harga_satuan' => $this->plain((string) $i->harga_satuan)];
        }

        return $out;
    }

    // ------------------------------------------------------------------ Internal

    /**
     * Gabungkan item pilihan RAB Tahunan dan item di luar RAB menjadi baris siap simpan.
     *
     * @param array<int,BudgetRequestItem> $existing item di luar RAB yang sudah ada (id => model)
     *
     * @return list<array<string,mixed>>
     *
     * @throws DomainException
     */
    private function rows(array $d, User $user, BudgetRequest $plan, array $existing): array
    {
        $out = [];
        $seen = [];
        foreach (array_values((array) ($d['plan'] ?? [])) as $p) {
            $pid = (int) ($p['plan_item_id'] ?? 0);
            if (isset($seen[$pid])) {
                throw new DomainException('Satu item RAB Tahunan dipilih dua kali.');
            }
            $seen[$pid] = true;

            $pi = BudgetRequestItem::query()->where('budget_request_id', $plan->id)->find($pid);
            if (! $pi) {
                throw new DomainException('Ada item yang bukan bagian dari RAB Tahunan acuan divisi ini.');
            }
            if (BudgetRequestItem::query()->where('claim_item_id', $pid)->exists()) {
                throw new DomainException("Item \"{$pi->uraian}\" sudah diajukan di RAB Bulanan lain dan tidak bisa diajukan lagi.");
            }
            $volume = $this->plans->num(($p['volume'] ?? '') === '' ? $pi->volume : $p['volume'], "Item \"{$pi->uraian}\": volume", true);
            $harga = $this->plans->num(($p['harga_satuan'] ?? '') === '' ? $pi->harga_satuan : $p['harga_satuan'], "Item \"{$pi->uraian}\": harga satuan", false);

            $out[] = [
                'id' => null, 'kategori' => $pi->kategori, 'account_id' => $pi->account_id, 'jenis_pengeluaran' => $pi->jenis_pengeluaran,
                'uraian' => $pi->uraian, 'spesifikasi' => $pi->spesifikasi, 'volume' => $volume, 'satuan' => $pi->satuan,
                'harga_satuan' => $harga, 'jumlah' => bcmul($volume, $harga, 4), 'bulan_rencana' => null, 'sumber_harga' => $pi->sumber_harga,
                'is_online' => (bool) $pi->is_online, 'plan_item_id' => $pid, 'di_luar_rab' => false,
            ];
        }

        $extra = array_values((array) ($d['items'] ?? []));
        if ($extra !== []) {
            foreach ($this->plans->normalizeItems($extra, $this->plans->mayAssignAccounts($user), $existing) as $row) {
                $out[] = ['bulan_rencana' => null, 'plan_item_id' => null, 'di_luar_rab' => true] + $row;
            }
        }

        if ($out === []) {
            throw new DomainException('RAB Bulanan minimal punya satu item: pilih dari RAB Tahunan atau tambahkan item di luar RAB.');
        }

        return $out;
    }

    /** @throws DomainException */
    private function bulan(mixed $v): int
    {
        $v = (int) $v;
        if ($v < 1 || $v > 12) {
            throw new DomainException('Bulan harus 1 sampai 12.');
        }

        return $v;
    }

    private function judul(int $bulan, int $tahun, string $namaDivisi): string
    {
        return mb_substr('RAB Bulanan ' . (BudgetController::BULAN[$bulan] ?? $bulan) . " {$tahun} - {$namaDivisi}", 0, 150);
    }

    /** @param list<array<string,mixed>> $rows */
    private function sum(array $rows): string
    {
        return array_reduce($rows, fn (string $c, array $r) => bcadd($c, $r['jumlah'], 4), '0.0000');
    }

    private function plain(string $v): string
    {
        return str_contains($v, '.') ? rtrim(rtrim($v, '0'), '.') : $v;
    }

    private function blankToNull(?string $v): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : $v;
    }
}
