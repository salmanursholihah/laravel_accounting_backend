<?php

namespace App\Services\Accounting\Reports;

use App\Services\Accounting\Support\Money;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Penjualan dan Laporan Pembelian (Tahap 10). Hanya membaca; semua query terfilter company_id perusahaan aktif.
 *
 * Dasar: dokumen berstatus POSTED dengan tanggal di dalam rentang (faktur dan retur, masing-masing menurut tanggalnya sendiri).
 * Dokumen Void tidak dihitung sama sekali. Neto = faktur - retur. Pengelompokan:
 *   kontak : per pelanggan/pemasok
 *   bulan  : per bulan (YYYY-MM)
 *   barang : per barang, dari BARIS dokumen (qty dan jumlah baris, yaitu setelah diskon baris, sebelum diskon header dan pajak).
 *            Baris tanpa barang (jasa/akun) dikelompokkan sebagai 'tanpa barang'.
 * Total di bagian atas selalu dari header dokumen (DPP, pajak, total), apa pun pengelompokannya.
 */
class SalesPurchaseReportService
{
    public const KELOMPOK = ['kontak', 'bulan', 'barang'];

    private const SIDES = [
        'penjualan' => ['inv' => 'sales_invoices', 'line' => 'sales_invoices_lines', 'fk' => 'sales_invoice_id', 'ret' => 'sales_returns', 'rline' => 'sales_returns_lines', 'rfk' => 'sales_return_id'],
        'pembelian' => ['inv' => 'purchase_invoices', 'line' => 'purchase_invoices_lines', 'fk' => 'purchase_invoice_id', 'ret' => 'purchase_returns', 'rline' => 'purchase_returns_lines', 'rfk' => 'purchase_return_id'],
    ];

    public function __construct(private CurrentCompany $current)
    {
    }

    /** @param string $sisi 'penjualan' | 'pembelian' */
    public function build(string $sisi, string $dari, string $sampai, string $kelompok = 'kontak'): array
    {
        $s = self::SIDES[$sisi] ?? throw new \InvalidArgumentException('Sisi laporan tidak dikenal.');
        if (! in_array($kelompok, self::KELOMPOK, true)) {
            throw new \InvalidArgumentException('Pengelompokan tidak dikenal.');
        }

        $total = $this->financialRows($s, "'all'", $dari, $sampai)['all'] ?? $this->blankFin();

        $rows = match ($kelompok) {
            'kontak' => $this->byContact($s, $dari, $sampai),
            'bulan' => $this->byMonth($s, $dari, $sampai),
            'barang' => $this->byItem($s, $dari, $sampai),
        };

        return ['sisi' => $sisi, 'periode' => ['dari' => $dari, 'sampai' => $sampai], 'kelompok' => $kelompok, 'total' => $total, 'rows' => $rows];
    }

    // ------------------------------------------------------------------------------------------- header

    private function blankFin(): array
    {
        $z = Money::round('0');

        return ['jumlah_faktur' => 0, 'jumlah_retur' => 0, 'subtotal' => $z, 'diskon' => $z, 'dpp' => $z, 'pajak' => $z, 'total' => $z,
            'retur_dpp' => $z, 'retur_pajak' => $z, 'retur_total' => $z, 'neto_dpp' => $z, 'neto_pajak' => $z, 'neto_total' => $z];
    }

    /** @return array<string, array> kunci kelompok (string) => angka faktur + retur + neto */
    private function financialRows(array $s, string $groupExpr, string $dari, string $sampai, string $alias = ''): array
    {
        $inv = $this->aggregate($s['inv'], $groupExpr, $dari, $sampai);
        $ret = $this->aggregate($s['ret'], $groupExpr, $dari, $sampai);

        $out = [];
        foreach (array_unique(array_merge(array_keys($inv), array_keys($ret))) as $k) {
            $i = $inv[$k] ?? null;
            $r = $ret[$k] ?? null;
            $f = $this->blankFin();
            if ($i) {
                $f['jumlah_faktur'] = (int) $i->n;
                $f['subtotal'] = Money::round((string) $i->subtotal);
                $f['diskon'] = Money::round((string) $i->diskon);
                $f['dpp'] = Money::round((string) $i->dpp);
                $f['pajak'] = Money::round((string) $i->pajak);
                $f['total'] = Money::round((string) $i->total);
            }
            if ($r) {
                $f['jumlah_retur'] = (int) $r->n;
                $f['retur_dpp'] = Money::round((string) $r->dpp);
                $f['retur_pajak'] = Money::round((string) $r->pajak);
                $f['retur_total'] = Money::round((string) $r->total);
            }
            $f['neto_dpp'] = Money::round(Money::sub($f['dpp'], $f['retur_dpp']));
            $f['neto_pajak'] = Money::round(Money::sub($f['pajak'], $f['retur_pajak']));
            $f['neto_total'] = Money::round(Money::sub($f['total'], $f['retur_total']));
            $out[(string) $k] = $f;
        }

        return $out;
    }

    /** @return array<string, object> */
    private function aggregate(string $table, string $groupExpr, string $dari, string $sampai): array
    {
        $rows = DB::select(
            "SELECT {$groupExpr} AS g, COUNT(*) AS n, COALESCE(SUM(subtotal), 0) AS subtotal, COALESCE(SUM(diskon), 0) AS diskon,
                    COALESCE(SUM(dpp), 0) AS dpp, COALESCE(SUM(total_pajak), 0) AS pajak, COALESCE(SUM(total), 0) AS total
             FROM {$table}
             WHERE company_id = ? AND status = 'posted' AND tanggal BETWEEN ? AND ?
             GROUP BY g",
            [$this->current->id(), $dari, $sampai]
        );

        $out = [];
        foreach ($rows as $r) {
            $out[(string) $r->g] = $r;
        }

        return $out;
    }

    private function byContact(array $s, string $dari, string $sampai): array
    {
        $fin = $this->financialRows($s, 'contact_id', $dari, $sampai);
        $ids = array_map('intval', array_keys($fin));
        $names = $ids === [] ? [] : collect(DB::select(
            'SELECT id, kode, nama FROM contacts WHERE company_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge([$this->current->id()], $ids)
        ))->keyBy('id');

        $rows = [];
        foreach ($fin as $id => $f) {
            $n = $names[(int) $id] ?? null;
            $rows[] = ['contact_id' => (int) $id, 'kode' => $n->kode ?? null, 'nama' => $n->nama ?? ('#' . $id)] + $f;
        }

        return $this->sortByNeto($rows);
    }

    private function byMonth(array $s, string $dari, string $sampai): array
    {
        $fin = $this->financialRows($s, 'SUBSTR(tanggal, 1, 7)', $dari, $sampai);
        ksort($fin);
        $rows = [];
        foreach ($fin as $bulan => $f) {
            $rows[] = ['bulan' => (string) $bulan] + $f;
        }

        return $rows;
    }

    // ------------------------------------------------------------------------------------------- barang

    private function byItem(array $s, string $dari, string $sampai): array
    {
        $inv = $this->lineAggregate($s['line'], $s['inv'], $s['fk'], $dari, $sampai);
        $ret = $this->lineAggregate($s['rline'], $s['ret'], $s['rfk'], $dari, $sampai);

        $keys = array_unique(array_merge(array_keys($inv), array_keys($ret)));
        $ids = array_values(array_filter(array_map(fn ($k) => $k === '' ? null : (int) $k, $keys)));
        $items = $ids === [] ? [] : collect(DB::select(
            'SELECT id, kode, nama FROM items WHERE company_id = ? AND id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge([$this->current->id()], $ids)
        ))->keyBy('id');

        $rows = [];
        foreach ($keys as $k) {
            $i = $inv[$k] ?? null;
            $r = $ret[$k] ?? null;
            $qty = Money::round((string) ($i->q ?? '0'));
            $jml = Money::round((string) ($i->j ?? '0'));
            $rq = Money::round((string) ($r->q ?? '0'));
            $rj = Money::round((string) ($r->j ?? '0'));
            $it = $k === '' ? null : ($items[(int) $k] ?? null);

            $rows[] = [
                'item_id' => $k === '' ? null : (int) $k, 'kode' => $it->kode ?? null, 'nama' => $k === '' ? 'Tanpa barang (jasa / akun)' : ($it->nama ?? ('#' . $k)),
                'qty' => $qty, 'jumlah' => $jml, 'retur_qty' => $rq, 'retur_jumlah' => $rj,
                'neto_qty' => Money::round(Money::sub($qty, $rq)), 'neto_jumlah' => Money::round(Money::sub($jml, $rj)),
            ];
        }
        usort($rows, fn ($a, $b) => Money::cmp($b['neto_jumlah'], $a['neto_jumlah']) ?: strcmp((string) $a['nama'], (string) $b['nama']));

        return $rows;
    }

    /** @return array<string, object> item_id ('' bila tanpa barang) => {q, j} */
    private function lineAggregate(string $lineTable, string $headTable, string $fk, string $dari, string $sampai): array
    {
        $rows = DB::select(
            "SELECT l.item_id AS g, COALESCE(SUM(l.qty), 0) AS q, COALESCE(SUM(l.jumlah), 0) AS j
             FROM {$lineTable} l
             JOIN {$headTable} h ON h.id = l.{$fk} AND h.company_id = l.company_id
             WHERE l.company_id = ? AND h.status = 'posted' AND h.tanggal BETWEEN ? AND ?
             GROUP BY l.item_id",
            [$this->current->id(), $dari, $sampai]
        );

        $out = [];
        foreach ($rows as $r) {
            $out[$r->g === null ? '' : (string) $r->g] = $r;
        }

        return $out;
    }

    private function sortByNeto(array $rows): array
    {
        usort($rows, fn ($a, $b) => Money::cmp($b['neto_total'], $a['neto_total']) ?: strcmp((string) $a['nama'], (string) $b['nama']));

        return $rows;
    }
}
