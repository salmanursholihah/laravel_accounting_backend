<?php

namespace App\Services\Platform\Integrity;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Pemeriksaan integritas malam (Tahap 8 bagian 8). Hanya MEMBACA dan hanya menghasilkan JUMLAH baris bermasalah per perusahaan:
 * tidak ada nilai uang, nomor dokumen, atau isi jurnal yang keluar dari kelas ini.
 */
class IntegrityChecker
{
    public const CHECKS = [
        'jurnal_seimbang' => 'Total jurnal sama dengan jumlah baris',
        'saldo_akun' => 'Saldo ringkas akun sama dengan baris jurnal',
        'saldo_stok' => 'Saldo stok sama dengan buku besar stok',
        'sisa_tagihan' => 'Sisa tagihan faktur penjualan wajar',
        'sisa_tagihan_beli' => 'Sisa tagihan faktur pembelian wajar',
    ];

    /** @return array<string, ?int> kode cek => jumlah temuan (null = pemeriksaan galat) */
    public function checkCompany(int $cid): array
    {
        $out = [];
        foreach (array_keys(self::CHECKS) as $k) {
            try {
                $out[$k] = $this->{'c_' . $k}($cid);
            } catch (Throwable) {
                $out[$k] = null;
            }
        }

        return $out;
    }

    private function c_jurnal_seimbang(int $cid): int
    {
        return (int) DB::selectOne(
            'SELECT COUNT(*) AS n FROM journals j LEFT JOIN (SELECT journal_id, SUM(debit) d, SUM(kredit) k FROM journal_lines WHERE company_id = ? GROUP BY journal_id) l ON l.journal_id = j.id
             WHERE j.company_id = ? AND (l.journal_id IS NULL OR l.d <> j.total_debit OR l.k <> j.total_kredit OR l.d <> l.k)', [$cid, $cid])->n;
    }

    private function c_saldo_akun(int $cid): int
    {
        if (! Schema::hasTable('account_balances')) {
            return 0;
        }
        $lines = 'SELECT jl.account_id, j.period_id, SUM(jl.debit) d, SUM(jl.kredit) k FROM journal_lines jl JOIN journals j ON j.id = jl.journal_id AND j.company_id = jl.company_id WHERE jl.company_id = ? AND j.is_closing = 0 GROUP BY jl.account_id, j.period_id';
        $a = (int) DB::selectOne("SELECT COUNT(*) AS n FROM account_balances ab LEFT JOIN ($lines) x ON x.account_id = ab.account_id AND x.period_id = ab.period_id
            WHERE ab.company_id = ? AND (ab.debit <> COALESCE(x.d, 0) OR ab.kredit <> COALESCE(x.k, 0))", [$cid, $cid])->n;
        $b = (int) DB::selectOne("SELECT COUNT(*) AS n FROM ($lines) x LEFT JOIN account_balances ab ON ab.company_id = ? AND ab.account_id = x.account_id AND ab.period_id = x.period_id WHERE ab.account_id IS NULL", [$cid, $cid])->n;

        return $a + $b;
    }

    private function c_saldo_stok(int $cid): int
    {
        return (int) DB::selectOne(
            'SELECT COUNT(*) AS n FROM stock_balances b LEFT JOIN (SELECT item_id, warehouse_id, SUM(qty_masuk - qty_keluar) q FROM stock_ledger WHERE company_id = ? GROUP BY item_id, warehouse_id) l
             ON l.item_id = b.item_id AND l.warehouse_id = b.warehouse_id WHERE b.company_id = ? AND b.qty_saldo <> COALESCE(l.q, 0)', [$cid, $cid])->n;
    }

    private function c_sisa_tagihan(int $cid): int
    {
        return (int) DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'posted')
            ->where(fn ($q) => $q->whereColumn('sisa_tagihan', '>', 'total')->orWhereColumn('total_dibayar', '>', 'total'))->count();
    }

    /** SA-11: faktur pembelian terposting tidak boleh punya sisa melebihi total, terbayar melebihi total, atau sisa negatif. Retur mengurangi sisa, jadi sisa + terbayar boleh kurang dari total. */
    private function c_sisa_tagihan_beli(int $cid): int
    {
        return (int) DB::table('purchase_invoices')->where('company_id', $cid)->where('status', 'posted')
            ->where(fn ($q) => $q->whereColumn('sisa_tagihan', '>', 'total')->orWhereColumn('total_dibayar', '>', 'total')->orWhere('sisa_tagihan', '<', 0))->count();
    }
}
