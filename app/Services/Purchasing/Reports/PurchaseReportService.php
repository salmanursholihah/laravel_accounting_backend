<?php

namespace App\Services\Purchasing\Reports;

use App\Services\Accounting\Support\Money;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/**
 * Laporan Pembelian (fitur daftar_laporan). Hanya dokumen berstatus posted. Retur pembelian posted pada rentang tanggal yang sama
 * dikurangkan: bersih = total faktur - total retur. 'total' memuat pajak dan ongkir sesuai dokumen.
 * kelompok: bulan | pemasok | barang | faktur (daftar, paginasi keyset by before_id)
 */
class PurchaseReportService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    public function build(string $kelompok, string $dari, string $sampai, ?int $contactId = null, ?int $beforeId = null, int $limit = 50): array
    {
        $meta = ['kelompok' => $kelompok, 'periode' => ['dari' => $dari, 'sampai' => $sampai]];

        return match ($kelompok) {
            'faktur' => $meta + $this->faktur($dari, $sampai, $contactId, $beforeId, $limit),
            'barang' => $meta + $this->barang($dari, $sampai, $contactId),
            default => $meta + $this->header($kelompok, $dari, $sampai, $contactId),
        };
    }

    private function header(string $kelompok, string $dari, string $sampai, ?int $contactId): array
    {
        $cid = $this->current->id();
        $key = $kelompok === 'bulan' ? "DATE_FORMAT(d.tanggal, '%Y-%m')" : 'd.contact_id';
        $cf = $contactId ? ' AND d.contact_id = ' . (int) $contactId : '';
        $q = fn (string $tbl, string $sel) => DB::select(
            "SELECT {$key} AS k, {$sel} FROM {$tbl} d WHERE d.company_id = ? AND d.status = 'posted' AND d.tanggal BETWEEN ? AND ?{$cf} GROUP BY k",
            [$cid, $dari, $sampai]
        );
        $inv = $q('purchase_invoices', 'COUNT(*) AS n, SUM(d.subtotal) AS subtotal, SUM(d.diskon) AS diskon, SUM(d.total_pajak) AS pajak, SUM(d.total) AS total');
        $ret = collect($q('purchase_returns', 'SUM(d.total) AS total'))->keyBy('k');

        $names = [];
        if ($kelompok === 'pemasok') {
            $names = DB::table('contacts')->where('company_id', $cid)->whereIn('id', collect($inv)->pluck('k')->all())->get(['id', 'kode', 'nama'])->keyBy('id');
        }
        $rows = [];
        $tot = ['jumlah_faktur' => 0, 'subtotal' => '0', 'diskon' => '0', 'pajak' => '0', 'total' => '0', 'retur' => '0', 'bersih' => '0'];
        foreach ($inv as $r) {
            $retur = Money::round((string) ($ret[$r->k]->total ?? '0'));
            $row = [
                'kunci' => $r->k, 'jumlah_faktur' => (int) $r->n, 'subtotal' => Money::round((string) $r->subtotal), 'diskon' => Money::round((string) $r->diskon),
                'pajak' => Money::round((string) $r->pajak), 'total' => Money::round((string) $r->total), 'retur' => $retur,
            ];
            $row['bersih'] = Money::sub($row['total'], $retur);
            if ($kelompok === 'pemasok') {
                $row += ['kode' => $names[$r->k]->kode ?? null, 'nama' => $names[$r->k]->nama ?? null];
            }
            foreach (['subtotal', 'diskon', 'pajak', 'total', 'retur', 'bersih'] as $c) {
                $tot[$c] = Money::add($tot[$c], $row[$c]);
            }
            $tot['jumlah_faktur'] += $row['jumlah_faktur'];
            $rows[] = $row;
        }
        usort($rows, fn ($a, $b) => $kelompok === 'bulan' ? strcmp($a['kunci'], $b['kunci']) : Money::cmp($b['bersih'], $a['bersih']));

        return ['data' => $rows, 'total' => $tot];
    }

    private function barang(string $dari, string $sampai, ?int $contactId): array
    {
        $cid = $this->current->id();
        $cf = $contactId ? ' AND h.contact_id = ' . (int) $contactId : '';
        $q = fn (string $hdr, string $lines, string $fk) => DB::select(
            "SELECT l.item_id AS k, SUM(l.qty) AS qty, SUM(l.jumlah) AS jumlah
             FROM {$lines} l JOIN {$hdr} h ON h.id = l.{$fk} AND h.company_id = l.company_id
             WHERE l.company_id = ? AND l.item_id IS NOT NULL AND h.status = 'posted' AND h.tanggal BETWEEN ? AND ?{$cf} GROUP BY l.item_id",
            [$cid, $dari, $sampai]
        );
        $inv = $q('purchase_invoices', 'purchase_invoices_lines', 'purchase_invoice_id');
        $ret = collect($q('purchase_returns', 'purchase_returns_lines', 'purchase_return_id'))->keyBy('k');
        $items = DB::table('items')->where('company_id', $cid)->whereIn('id', collect($inv)->pluck('k')->all())->get(['id', 'kode', 'nama'])->keyBy('id');

        $rows = [];
        $tot = ['qty' => '0', 'jumlah' => '0', 'qty_retur' => '0', 'jumlah_retur' => '0', 'jumlah_bersih' => '0'];
        foreach ($inv as $r) {
            $row = [
                'item_id' => (int) $r->k, 'kode' => $items[$r->k]->kode ?? null, 'nama' => $items[$r->k]->nama ?? null,
                'qty' => Money::round((string) $r->qty), 'jumlah' => Money::round((string) $r->jumlah),
                'qty_retur' => Money::round((string) ($ret[$r->k]->qty ?? '0')), 'jumlah_retur' => Money::round((string) ($ret[$r->k]->jumlah ?? '0')),
            ];
            $row['jumlah_bersih'] = Money::sub($row['jumlah'], $row['jumlah_retur']);
            foreach ($tot as $c => $_) {
                $tot[$c] = Money::add($tot[$c], $row[$c]);
            }
            $rows[] = $row;
        }
        usort($rows, fn ($a, $b) => Money::cmp($b['jumlah_bersih'], $a['jumlah_bersih']));

        return ['data' => $rows, 'total' => $tot, 'catatan' => 'jumlah = nilai baris setelah diskon baris, sebelum pajak; diskon header tidak dialokasikan per barang.'];
    }

    private function faktur(string $dari, string $sampai, ?int $contactId, ?int $beforeId, int $limit): array
    {
        $q = DB::table('purchase_invoices as d')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'd.contact_id')->on('c.company_id', '=', 'd.company_id'))
            ->where('d.company_id', $this->current->id())->where('d.status', 'posted')->whereBetween('d.tanggal', [$dari, $sampai])->orderByDesc('d.id');
        if ($contactId) {
            $q->where('d.contact_id', $contactId);
        }
        if ($beforeId) {
            $q->where('d.id', '<', $beforeId);
        }
        $rows = $q->limit($limit + 1)->get(['d.id', 'd.nomor', 'd.no_faktur_pemasok', 'd.tanggal', 'd.contact_id', 'c.kode as kontak_kode', 'c.nama as kontak_nama', 'd.subtotal', 'd.diskon', 'd.total_pajak', 'd.total', 'd.sisa_tagihan', 'd.status_pembayaran']);
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit);

        return ['data' => $rows->values(), 'next_before_id' => $more ? $rows->last()->id : null];
    }
}
