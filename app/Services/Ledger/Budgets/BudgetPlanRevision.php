<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Revisi RAB Tahunan yang sudah final. RAB final tidak pernah diubah; revisi adalah RAB Tahunan BARU (jenis tahunan, revisi_dari_id terisi)
 * yang disalin dari RAB berlaku, melewati alur Akuntan dan Owner seperti biasa.
 *
 * Aturan:
 *  - Selama revisi belum final, RAB lama tetap berlaku (RAB Bulanan tetap bisa dibuat dari RAB lama).
 *  - Item RAB lama yang sedang dipakai RAB Bulanan (menunggu atau disetujui) terkunci di revisi: tidak boleh dihapus, dan uraian, volume,
 *    harga satuan, serta kode akunnya tidak boleh berubah. Item lain bebas diubah, dihapus, atau ditambah.
 *  - Saat revisi final, semua RAB Bulanan dipindahkan ke item padanannya di revisi (kunci "sekali pakai" ikut pindah, jadi item tetap tidak bisa
 *    diajukan dua kali). RAB lama ditandai digantikan dan tetap bisa dibuka/dicetak sebagai arsip.
 *  - Menu Anggaran tidak disentuh: RAB Bulanan yang sudah disetujui sudah menulis angkanya sendiri.
 */
class BudgetPlanRevision
{
    public const DOC = BudgetRequestService::DOC;

    public function __construct(private BudgetPlanService $plans, private AuditLogger $audit)
    {
    }

    /** Buat draft revisi dari RAB Tahunan yang berlaku. @throws DomainException */
    public function create(int $planId, User $user): BudgetRequest
    {
        return DB::transaction(function () use ($planId, $user) {
            $old = BudgetRequest::query()->lockForUpdate()->findOrFail($planId);
            if ($old->jenis !== BudgetRequest::TAHUNAN) {
                throw new DomainException('Hanya RAB Tahunan yang bisa direvisi.');
            }
            if ($old->status !== BudgetRequest::DISETUJUI) {
                throw new DomainException('Revisi hanya untuk RAB Tahunan yang sudah disetujui. RAB yang masih draft, menunggu, atau ditolak bisa diubah langsung.');
            }
            if ($old->isSuperseded()) {
                throw new DomainException('RAB Tahunan ini sudah digantikan revisi. Buat revisi dari RAB Tahunan yang berlaku.');
            }
            $ada = BudgetRequest::query()->where('revisi_dari_id', $old->id)->first();
            if ($ada) {
                throw new DomainException('Revisi untuk RAB ini sudah ada (' . ($ada->nomor ?: 'draft') . '). Lanjutkan revisi itu.');
            }
            $division = $this->plans->resolveDivision(['division_id' => $old->division_id], $user, null);
            if ((int) $division->id !== (int) $old->division_id) {
                throw new DomainException('Anda tidak termasuk divisi RAB Tahunan ini.');
            }

            $ke = (int) $old->revisi_ke + 1;
            $new = BudgetRequest::create([
                'jenis' => BudgetRequest::TAHUNAN, 'division_id' => $old->division_id, 'revisi_dari_id' => $old->id, 'revisi_ke' => $ke,
                'judul' => mb_substr("RAB Tahunan {$old->tahun} - {$division->nama} (Revisi {$ke})", 0, 150), 'tahun' => $old->tahun,
                'keterangan' => $old->keterangan, 'cadangan_persen' => $old->cadangan_persen,
                'status' => BudgetRequest::DRAFT, 'total' => $old->total, 'ronde' => 0,
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            foreach (BudgetRequestItem::query()->where('budget_request_id', $old->id)->orderBy('urut')->get() as $i) {
                BudgetRequestItem::create([
                    'budget_request_id' => $new->id, 'urut' => $i->urut, 'kategori' => $i->kategori, 'account_id' => $i->account_id,
                    'jenis_pengeluaran' => $i->jenis_pengeluaran, 'uraian' => $i->uraian, 'spesifikasi' => $i->spesifikasi, 'volume' => $i->volume,
                    'satuan' => $i->satuan, 'harga_satuan' => $i->harga_satuan, 'jumlah' => $i->jumlah, 'bulan_rencana' => $i->bulan_rencana,
                    'sumber_harga' => $i->sumber_harga, 'is_online' => $i->is_online, 'sumber_item_id' => $i->id,
                ]);
            }
            $this->audit->log(self::DOC, (int) $new->id, 'create', null, ['jenis' => 'tahunan', 'revisi_ke' => $ke, 'revisi_dari' => $old->nomor, 'tahun' => $old->tahun], null, null, (int) $user->getKey());

            return $new;
        });
    }

    /** @return list<string> pelanggaran kunci item (lihat BudgetPlanService::revisionConflicts). */
    public function conflicts(BudgetRequest $rev): array
    {
        return $this->plans->revisionConflicts($rev);
    }

    /**
     * Revisi disetujui final: pindahkan RAB Bulanan ke revisi dan tandai RAB lama digantikan. Dipanggil di dalam transaksi persetujuan
     * (BudgetRequestService::finalize); melempar DomainException = persetujuan batal seluruhnya.
     *
     * @return array{dipindah:int,bulanan:int,dilepas:int}
     *
     * @throws DomainException
     */
    public function apply(BudgetRequest $rev, User $by): array
    {
        $old = BudgetRequest::query()->lockForUpdate()->find($rev->revisi_dari_id);
        if (! $old || $old->status !== BudgetRequest::DISETUJUI || $old->isSuperseded()) {
            throw new DomainException('RAB Tahunan yang direvisi sudah tidak berlaku (sudah digantikan atau tidak ditemukan).');
        }
        if ((int) $old->division_id !== (int) $rev->division_id || (int) $old->tahun !== (int) $rev->tahun) {
            throw new DomainException('Revisi harus tetap pada divisi dan tahun anggaran RAB yang direvisi.');
        }
        $konflik = $this->plans->revisionConflicts($rev);
        if ($konflik !== []) {
            throw new DomainException($konflik[0]);
        }

        // 1) Item pemakaian bulanan (dan kunci sekali-pakainya) pindah ke item padanan di revisi.
        $peta = BudgetRequestItem::query()->where('budget_request_id', $rev->id)->whereNotNull('sumber_item_id')->pluck('id', 'sumber_item_id')->all();
        $dipindah = 0;
        foreach ($peta as $lama => $baru) {
            $dipindah += BudgetRequestItem::query()->where('plan_item_id', (int) $lama)->update(['plan_item_id' => (int) $baru]);
            BudgetRequestItem::query()->where('claim_item_id', (int) $lama)->update(['claim_item_id' => (int) $baru]);
        }

        // 2) Item RAB lama yang dihapus di revisi hanya bisa dipakai draft/ditolak (yang menunggu atau disetujui sudah dijaga kunci): barisnya dilepas.
        $idLama = BudgetRequestItem::query()->where('budget_request_id', $old->id)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $sisa = $idLama === [] ? collect() : BudgetRequestItem::query()->whereIn('plan_item_id', $idLama)->get();
        $dokumen = [];
        foreach ($sisa as $it) {
            $dokumen[(int) $it->budget_request_id][] = (string) $it->uraian;
            $it->delete();
        }
        foreach ($dokumen as $docId => $uraian) {
            $total = (string) BudgetRequestItem::query()->where('budget_request_id', $docId)->sum('jumlah');
            BudgetRequest::query()->whereKey($docId)->update(['total' => bcadd($total, '0', 4)]);
            $this->audit->log(self::DOC, (int) $docId, 'revisi_item_dilepas', null, ['item' => $uraian, 'revisi' => $rev->nomor], null, null, (int) $by->getKey());
        }

        // 3) RAB Bulanan memakai revisi sebagai acuan; RAB lama menjadi arsip.
        $bulanan = BudgetRequest::query()->where('jenis', BudgetRequest::BULANAN)->where('rab_tahunan_id', $old->id)->update(['rab_tahunan_id' => $rev->id]);
        $old->forceFill(['digantikan_oleh_id' => $rev->id, 'updated_by' => $by->getKey()])->save();
        $this->audit->log(self::DOC, (int) $old->id, 'superseded', null, ['digantikan_oleh' => $rev->nomor, 'revisi_ke' => $rev->revisi_ke], null, null, (int) $by->getKey());

        return ['dipindah' => $dipindah, 'bulanan' => $bulanan, 'dilepas' => $sisa->count()];
    }
}
