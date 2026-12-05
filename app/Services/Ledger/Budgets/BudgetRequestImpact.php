<?php

namespace App\Services\Ledger\Budgets;

use App\Http\Controllers\Web\Ledger\BudgetMonitorController;
use App\Models\BudgetRequest;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Angka bantu RAB (hanya baca, tidak mengubah data):
 *  - pending(): efek RAB berstatus MENUNGGU terhadap anggaran aktif, untuk Monitor Anggaran ("jika disetujui"). Mencakup RAB ringkas dan RAB Bulanan.
 *  - outsidePlan(): total item "Di luar RAB" (RAB Bulanan disetujui) per akun, untuk Monitor Anggaran.
 *  - forRequest(): per baris RAB, anggaran saat ini dan realisasi bulan itu, untuk membantu penyetuju menimbang.
 * Aturan "efek" mengikuti penerapan RAB (BudgetRequestService::apply): kunci (nama=judul, tahun, akun, bulan) yang sudah ada
 * DIGANTI nominalnya, yang belum ada DITAMBAH. Selisihnya = nominal RAB - anggaran aktif saat ini pada kunci itu (0 bila belum ada).
 * Bila beberapa RAB menunggu menyentuh kunci yang sama, RAB terbaru (id terbesar) dianggap yang berlaku, karena urutan persetujuan belum diketahui.
 */
class BudgetRequestImpact
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /**
     * Efek semua RAB menunggu: RAB ringkas (kunci sama = diganti, baru = ditambah) dan RAB Bulanan (item DITAMBAHKAN ke anggaran bulan itu).
     *
     * @return array<int,array{delta:string,jumlah:int,nomor:list<string>}> accountId => efek
     */
    public function pending(int $tahun, int $dari, int $sampai, ?string $nama): array
    {
        $out = $this->pendingRingkas($tahun, $dari, $sampai, $nama);
        foreach ($this->pendingMonthly($tahun, $dari, $sampai, $nama) as $accountId => $e) {
            $cur = $out[$accountId] ?? ['delta' => '0.0000', 'jumlah' => 0, 'nomor' => []];
            $out[$accountId] = ['delta' => bcadd($cur['delta'], $e['delta'], 4), 'jumlah' => $cur['jumlah'] + $e['jumlah'], 'nomor' => array_merge($cur['nomor'], $e['nomor'])];
        }

        return $out;
    }

    /**
     * RAB Bulanan menunggu. Penerapannya MENAMBAH, jadi efeknya = jumlah item per akun, tidak bergantung pada anggaran yang ada.
     * Item tanpa kode akun (di luar RAB yang belum dilengkapi Akuntan) belum bisa dipetakan ke akun dan tidak ikut dihitung.
     * Nama anggaran per divisi dan tahun mengikuti BudgetRequestService::monthlyBudgetName (dipakai juga untuk filter nama).
     *
     * @return array<int,array{delta:string,jumlah:int,nomor:list<string>}>
     */
    private function pendingMonthly(int $tahun, int $dari, int $sampai, ?string $nama): array
    {
        $rows = DB::table('budget_request_items as m')->join('budget_requests as r', 'r.id', '=', 'm.budget_request_id')->join('divisions as d', 'd.id', '=', 'r.division_id')
            ->where('r.company_id', $this->current->id())->where('r.jenis', BudgetRequest::BULANAN)->where('r.status', BudgetRequest::MENUNGGU)
            ->where('r.tahun', $tahun)->whereBetween('r.bulan', [$dari, $sampai])->whereNotNull('m.account_id')
            ->orderBy('r.id')->get(['r.id as rid', 'r.nomor', 'd.nama as divisi', 'm.account_id', 'm.jumlah']);

        $out = [];
        foreach ($rows as $row) {
            if ($nama && $nama !== BudgetRequestService::monthlyBudgetName((string) $row->divisi, $tahun)) {
                continue;
            }
            $e = $out[$row->account_id] ?? ['delta' => '0.0000', 'jumlah' => 0, 'nomor' => [], '_rid' => []];
            $e['delta'] = bcadd($e['delta'], (string) $row->jumlah, 4);
            if (! in_array($row->rid, $e['_rid'], true)) {
                $e['_rid'][] = $row->rid;
                $e['nomor'][] = (string) ($row->nomor ?? '#' . $row->rid);
            }
            $e['jumlah'] = count($e['_rid']);
            $out[$row->account_id] = $e;
        }

        return array_map(fn ($e) => ['delta' => $e['delta'], 'jumlah' => $e['jumlah'], 'nomor' => $e['nomor']], $out);
    }

    /**
     * Item "Di luar RAB" pada RAB Bulanan yang SUDAH disetujui (sudah ikut di menu Anggaran), per akun, pada rentang bulan itu.
     * Bila $divisionId diisi, hanya divisi itu.
     *
     * @return array<int,string> accountId => jumlah
     */
    public function outsidePlan(int $tahun, int $dari, int $sampai, ?int $divisionId): array
    {
        return DB::table('budget_request_items as m')->join('budget_requests as r', 'r.id', '=', 'm.budget_request_id')
            ->where('r.company_id', $this->current->id())->where('r.jenis', BudgetRequest::BULANAN)->where('r.status', BudgetRequest::DISETUJUI)
            ->where('r.tahun', $tahun)->whereBetween('r.bulan', [$dari, $sampai])->where('m.di_luar_rab', true)->whereNotNull('m.account_id')
            ->when($divisionId, fn ($q) => $q->where('r.division_id', $divisionId))
            ->selectRaw('m.account_id as account_id, SUM(m.jumlah) as total')->groupBy('m.account_id')->pluck('total', 'account_id')
            ->map(fn ($v) => bcadd((string) $v, '0', 4))->all();
    }

    /** @return array<int,array{delta:string,jumlah:int,nomor:list<string>}> accountId => efek */
    private function pendingRingkas(int $tahun, int $dari, int $sampai, ?string $nama): array
    {
        $cid = $this->current->id();
        $lines = DB::table('budget_request_lines as l')->join('budget_requests as r', 'r.id', '=', 'l.budget_request_id')
            ->where('r.company_id', $cid)->where('r.status', BudgetRequest::MENUNGGU)->where('r.tahun', $tahun)
            ->whereBetween('l.periode', [$dari, $sampai])->when($nama, fn ($q) => $q->where('r.judul', $nama))
            ->orderBy('r.id')->get(['r.id as rid', 'r.nomor', 'r.judul', 'l.account_id', 'l.periode', 'l.nominal']);
        if ($lines->isEmpty()) {
            return [];
        }

        $byKey = [];
        foreach ($lines as $l) {
            $byKey["{$l->judul}|{$l->account_id}|{$l->periode}"] = $l; // id terbesar menang
        }
        $now = $this->activeBudgets($tahun, $lines->pluck('judul')->unique()->all());

        $out = [];
        foreach ($byKey as $key => $l) {
            $delta = bcsub((string) $l->nominal, $now[$key] ?? '0', 4);
            $e = $out[$l->account_id] ?? ['delta' => '0.0000', 'jumlah' => 0, 'nomor' => [], '_rid' => []];
            $e['delta'] = bcadd($e['delta'], $delta, 4);
            if (! in_array($l->rid, $e['_rid'], true)) {
                $e['_rid'][] = $l->rid;
                $e['nomor'][] = (string) ($l->nomor ?? '#' . $l->rid);
            }
            $e['jumlah'] = count($e['_rid']);
            $out[$l->account_id] = $e;
        }

        return array_map(fn ($e) => ['delta' => $e['delta'], 'jumlah' => $e['jumlah'], 'nomor' => $e['nomor']], $out);
    }

    /** @return array<int,array{saat_ini:string,realisasi:string}> lineId => angka pembanding */
    public function forRequest(BudgetRequest $req): array
    {
        $lines = DB::table('budget_request_lines')->where('budget_request_id', $req->id)->get(['id', 'account_id', 'periode']);
        if ($lines->isEmpty()) {
            return [];
        }
        $now = $this->activeBudgets((int) $req->tahun, [$req->judul]);
        $ids = $lines->pluck('account_id')->unique()->all();
        $tipe = DB::table('accounts')->where('company_id', $this->current->id())->whereIn('id', $ids)->pluck('tipe', 'id')->all();

        $real = DB::table('journal_lines')->where('company_id', $this->current->id())->whereIn('account_id', $ids)
            ->whereBetween('tanggal', [Carbon::create((int) $req->tahun, 1, 1)->toDateString(), Carbon::create((int) $req->tahun, 12, 1)->endOfMonth()->toDateString()])
            ->selectRaw('account_id, MONTH(tanggal) AS m, SUM(debit) AS d, SUM(kredit) AS k')->groupBy('account_id', DB::raw('MONTH(tanggal)'))->get()
            ->keyBy(fn ($r) => "{$r->account_id}|{$r->m}");

        $out = [];
        foreach ($lines as $l) {
            $r = $real->get("{$l->account_id}|{$l->periode}");
            $d = $r ? (string) $r->d : '0';
            $k = $r ? (string) $r->k : '0';
            $out[$l->id] = [
                'saat_ini' => $now["{$req->judul}|{$l->account_id}|{$l->periode}"] ?? '0',
                'realisasi' => in_array($tipe[$l->account_id] ?? null, BudgetMonitorController::NORMAL_DEBIT, true) ? bcsub($d, $k, 4) : bcsub($k, $d, 4),
            ];
        }

        return $out;
    }

    /** @param list<string> $namaList @return array<string,string> "nama|akun|bulan" => nominal anggaran AKTIF */
    private function activeBudgets(int $tahun, array $namaList): array
    {
        $out = [];
        foreach (DB::table('budgets')->where('company_id', $this->current->id())->where('is_aktif', true)->where('tahun', $tahun)
            ->whereIn('nama', $namaList)->get(['nama', 'account_id', 'periode', 'nominal']) as $b) {
            $out["{$b->nama}|{$b->account_id}|{$b->periode}"] = (string) $b->nominal;
        }

        return $out;
    }
}
