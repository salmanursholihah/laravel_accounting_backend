<?php

namespace App\Services\Ledger\Budgets;

use App\Models\BudgetRequest;
use App\Models\BudgetRequestItem;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Angka bantu RAB Tahunan dan RAB Bulanan (hanya baca, tidak mengubah data).
 *  - forPlan()   : realisasi RAB Tahunan lewat RAB Bulanan: nilai yang sudah diajukan, sisa item yang belum, dan total "Di luar RAB" divisi itu pada tahun itu.
 *  - forMonthly(): perbandingan item RAB Bulanan dengan item RAB Tahunan acuannya (selisih, ditandai bila lebih besar).
 * "Sudah diajukan" = item terkunci oleh RAB Bulanan yang menunggu atau disetujui. Draft, ditolak, dan ditarik tidak dihitung (kunci sudah lepas).
 */
class BudgetPlanRealization
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /**
     * @return array{
     *   rab_total:string, diajukan_item:int, diajukan_rab:string, diajukan_nilai:string, disetujui_item:int, disetujui_nilai:string,
     *   menunggu_item:int, menunggu_nilai:string, selisih:string, sisa_item:int, sisa_nilai:string,
     *   luar_item:int, luar_nilai:string, luar_disetujui:string, luar_menunggu:string,
     *   pakai:array<int,array{status:string,bulan:int,nomor:?string,request_id:int,jumlah:string}>
     * }
     */
    public function forPlan(BudgetRequest $plan): array
    {
        $cid = $this->current->id();
        $items = BudgetRequestItem::query()->where('budget_request_id', $plan->id)->orderBy('urut')->get(['id', 'jumlah']);
        $ids = $items->pluck('id')->all();

        $used = $ids === [] ? collect() : DB::table('budget_request_items as m')->join('budget_requests as r', 'r.id', '=', 'm.budget_request_id')
            ->where('r.company_id', $cid)->where('r.jenis', BudgetRequest::BULANAN)->whereIn('r.status', [BudgetRequest::MENUNGGU, BudgetRequest::DISETUJUI])
            ->whereIn('m.plan_item_id', $ids)->orderBy('r.id')
            ->get(['m.plan_item_id as pid', 'm.jumlah', 'r.id as rid', 'r.nomor', 'r.bulan', 'r.status']);
        $pakai = [];
        foreach ($used as $u) {
            $pakai[(int) $u->pid] = ['status' => (string) $u->status, 'bulan' => (int) $u->bulan, 'nomor' => $u->nomor, 'request_id' => (int) $u->rid, 'jumlah' => (string) $u->jumlah];
        }

        $z = '0.0000';
        $r = [
            'rab_total' => $z, 'diajukan_item' => 0, 'diajukan_rab' => $z, 'diajukan_nilai' => $z, 'disetujui_item' => 0, 'disetujui_nilai' => $z,
            'menunggu_item' => 0, 'menunggu_nilai' => $z, 'selisih' => $z, 'sisa_item' => 0, 'sisa_nilai' => $z,
            'luar_item' => 0, 'luar_nilai' => $z, 'luar_disetujui' => $z, 'luar_menunggu' => $z, 'pakai' => $pakai,
        ];
        foreach ($items as $i) {
            $rab = (string) $i->jumlah;
            $r['rab_total'] = bcadd($r['rab_total'], $rab, 4);
            $p = $pakai[(int) $i->id] ?? null;
            if ($p === null) {
                $r['sisa_item']++;
                $r['sisa_nilai'] = bcadd($r['sisa_nilai'], $rab, 4);

                continue;
            }
            $r['diajukan_item']++;
            $r['diajukan_rab'] = bcadd($r['diajukan_rab'], $rab, 4);
            $r['diajukan_nilai'] = bcadd($r['diajukan_nilai'], $p['jumlah'], 4);
            if ($p['status'] === BudgetRequest::DISETUJUI) {
                $r['disetujui_item']++;
                $r['disetujui_nilai'] = bcadd($r['disetujui_nilai'], $p['jumlah'], 4);
            } else {
                $r['menunggu_item']++;
                $r['menunggu_nilai'] = bcadd($r['menunggu_nilai'], $p['jumlah'], 4);
            }
        }
        $r['selisih'] = bcsub($r['diajukan_nilai'], $r['diajukan_rab'], 4);

        // "Di luar RAB": semua RAB Bulanan divisi ini pada tahun anggaran yang sama (menunggu atau disetujui).
        $luar = DB::table('budget_request_items as m')->join('budget_requests as r', 'r.id', '=', 'm.budget_request_id')
            ->where('r.company_id', $cid)->where('r.jenis', BudgetRequest::BULANAN)->where('r.division_id', $plan->division_id)->where('r.tahun', $plan->tahun)
            ->whereIn('r.status', [BudgetRequest::MENUNGGU, BudgetRequest::DISETUJUI])->where('m.di_luar_rab', true)
            ->selectRaw('r.status as status, COUNT(*) as n, SUM(m.jumlah) as total')->groupBy('r.status')->get()->keyBy('status');
        foreach ($luar as $status => $row) {
            $total = bcadd((string) $row->total, '0', 4);
            $r['luar_item'] += (int) $row->n;
            $r['luar_nilai'] = bcadd($r['luar_nilai'], $total, 4);
            $r[$status === BudgetRequest::DISETUJUI ? 'luar_disetujui' : 'luar_menunggu'] = $total;
        }

        return $r;
    }

    /**
     * Perbandingan item RAB Bulanan yang berasal dari RAB Tahunan dengan nilai RAB-nya.
     *
     * @return array{rows:list<array{id:int,uraian:string,rab:string,aktual:string,selisih:string,lebih:bool,sama:bool}>,rab_total:string,aktual_total:string,selisih_total:string,ada_lebih:bool}
     */
    public function forMonthly(BudgetRequest $req): array
    {
        $mine = BudgetRequestItem::query()->where('budget_request_id', $req->id)->whereNotNull('plan_item_id')->orderBy('urut')->get();
        $plan = BudgetRequestItem::query()->whereIn('id', $mine->pluck('plan_item_id')->all())->get()->keyBy('id');

        $out = ['rows' => [], 'rab_total' => '0.0000', 'aktual_total' => '0.0000', 'selisih_total' => '0.0000', 'ada_lebih' => false];
        foreach ($mine as $m) {
            $pi = $plan->get($m->plan_item_id);
            if (! $pi) {
                continue;
            }
            $rab = bcadd((string) $pi->jumlah, '0', 4);
            $aktual = bcadd((string) $m->jumlah, '0', 4);
            $cmp = bccomp($aktual, $rab, 4);
            $out['rows'][] = ['id' => (int) $m->id, 'uraian' => (string) $m->uraian, 'rab' => $rab, 'aktual' => $aktual, 'selisih' => bcsub($aktual, $rab, 4), 'lebih' => $cmp > 0, 'sama' => $cmp === 0];
            $out['rab_total'] = bcadd($out['rab_total'], $rab, 4);
            $out['aktual_total'] = bcadd($out['aktual_total'], $aktual, 4);
            $out['ada_lebih'] = $out['ada_lebih'] || $cmp > 0;
        }
        $out['selisih_total'] = bcsub($out['aktual_total'], $out['rab_total'], 4);

        return $out;
    }
}
