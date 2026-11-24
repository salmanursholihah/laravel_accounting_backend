<?php

namespace App\Services\Accounting\Reports;

use App\Services\Accounting\Support\Money;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Arus Kas, metode langsung, dibaca dari jurnal (bukan dari dokumen), sehingga semua modul ikut.
 *  Kas = akun sub_tipe 'cash_bank'. Untuk tiap jurnal yang menyentuh kas, efek kas diatribusikan ke akun LAWAN:
 *  efek = kredit - debit pada baris non-kas (jurnal seimbang, jadi jumlahnya = perubahan kas jurnal itu).
 *  Transfer antar kas/bank tidak punya akun lawan non-kas, sehingga otomatis tidak tampil (biaya admin tampil sebagai kas keluar).
 *  Jurnal saldo awal (is_opening) tidak jadi arus; ia masuk Saldo Awal.
 * Klasifikasi (heuristik, ubah di classify() bila bagan akun Anda berbeda):
 *  pendanaan : ekuitas, atau kewajiban sub_tipe mengandung 'loan'
 *  investasi : aset sub_tipe mengandung 'fixed'/'depreciation', dan sub_tipe 'asset_disposal'
 *  operasi   : lainnya (pendapatan, beban, piutang, utang, persediaan, pajak, uang muka)
 */
class CashFlowService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    public function build(string $dari, string $sampai, string $mode = 'ringkas'): array
    {
        $cid = $this->current->id();

        $rows = DB::select(
            "SELECT a.id, a.kode, a.nama, a.tipe, a.sub_tipe, SUM(jl.kredit - jl.debit) AS efek
             FROM journal_lines jl
             JOIN journals j ON j.id = jl.journal_id AND j.company_id = jl.company_id
             JOIN accounts a ON a.id = jl.account_id AND a.company_id = jl.company_id
             WHERE jl.company_id = ? AND j.tanggal BETWEEN ? AND ? AND j.is_opening = 0
               AND (a.sub_tipe IS NULL OR a.sub_tipe <> 'cash_bank')
               AND jl.journal_id IN (
                   SELECT jl2.journal_id FROM journal_lines jl2
                   JOIN accounts a2 ON a2.id = jl2.account_id AND a2.company_id = jl2.company_id
                   JOIN journals j2 ON j2.id = jl2.journal_id AND j2.company_id = jl2.company_id
                   WHERE jl2.company_id = ? AND a2.sub_tipe = 'cash_bank' AND j2.tanggal BETWEEN ? AND ? AND j2.is_opening = 0)
             GROUP BY a.id, a.kode, a.nama, a.tipe, a.sub_tipe
             HAVING SUM(jl.kredit - jl.debit) <> 0
             ORDER BY a.kode",
            [$cid, $dari, $sampai, $cid, $dari, $sampai]
        );

        $sec = [];
        foreach (['operasi', 'investasi', 'pendanaan'] as $k) {
            $sec[$k] = ['masuk' => '0', 'keluar' => '0', 'bersih' => '0', 'rincian' => []];
        }
        foreach ($rows as $r) {
            $k = $this->classify($r->tipe, (string) $r->sub_tipe);
            $e = Money::round((string) $r->efek);
            $side = Money::cmp($e, '0') > 0 ? 'masuk' : 'keluar';
            $sec[$k][$side] = Money::add($sec[$k][$side], Money::cmp($e, '0') > 0 ? $e : Money::sub('0', $e));
            $sec[$k]['bersih'] = Money::add($sec[$k]['bersih'], $e);
            if ($mode === 'rinci') {
                $sec[$k]['rincian'][] = ['account_id' => (int) $r->id, 'kode' => $r->kode, 'nama' => $r->nama, 'efek_kas' => $e];
            }
        }

        foreach ($sec as $k => $v) { // format seragam 4 desimal (penjumlahan Money berskala 10)
            foreach (['masuk', 'keluar', 'bersih'] as $f) {
                $sec[$k][$f] = Money::round($v[$f]);
            }
        }

        $awal = $this->cashBalance("(j.tanggal < ? OR (j.is_opening = 1 AND j.tanggal BETWEEN ? AND ?))", [$dari, $dari, $sampai]);
        $akhir = $this->cashBalance('j.tanggal <= ?', [$sampai]);
        $naik = Money::add(Money::add($sec['operasi']['bersih'], $sec['investasi']['bersih']), $sec['pendanaan']['bersih']);

        return [
            'periode' => ['dari' => $dari, 'sampai' => $sampai], 'mode' => $mode,
            'saldo_awal' => $awal, 'aktivitas' => $sec, 'kenaikan_bersih' => Money::round($naik), 'saldo_akhir' => $akhir,
            'selisih_cek' => Money::round(Money::sub($akhir, Money::add($awal, $naik))), // harus 0; bukan 0 = ada jurnal kas tak terklasifikasi
        ];
    }

    private function classify(string $tipe, string $sub): string
    {
        if ($tipe === 'equity' || ($tipe === 'liability' && str_contains($sub, 'loan'))) {
            return 'pendanaan';
        }
        if (($tipe === 'asset' && (str_contains($sub, 'fixed') || str_contains($sub, 'depreciation'))) || $sub === 'asset_disposal') {
            return 'investasi';
        }

        return 'operasi';
    }

    private function cashBalance(string $where, array $bind): string
    {
        $r = DB::selectOne(
            "SELECT COALESCE(SUM(jl.debit - jl.kredit), 0) AS s
             FROM journal_lines jl
             JOIN journals j ON j.id = jl.journal_id AND j.company_id = jl.company_id
             JOIN accounts a ON a.id = jl.account_id AND a.company_id = jl.company_id
             WHERE jl.company_id = ? AND a.sub_tipe = 'cash_bank' AND {$where}",
            array_merge([$this->current->id()], $bind)
        );

        return Money::round((string) $r->s);
    }
}
