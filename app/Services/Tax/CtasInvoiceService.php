<?php

namespace App\Services\Tax;

use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use XMLWriter;

/**
 * e-Faktur Coretax (CTAS): memeriksa kelengkapan data Faktur Penjualan posted ber-PPN dan menyusun berkas XML untuk diunggah ke Coretax.
 * Tidak ada koneksi langsung ke DJP: berkas diunggah sendiri oleh pengguna, jadi tidak perlu kredensial. Tanpa jurnal.
 *
 * CATATAN: struktur XML mengikuti templat impor Coretax menurut pengetahuan penulis. Uji dulu dengan SATU faktur di Coretax
 * dan cocokkan nama elemen, kode satuan, dan kode transaksi dengan templat DJP terbaru sebelum dipakai untuk semua faktur.
 */
class CtasInvoiceService
{
    private const KODE_BARANG_JASA = '000000';   // kode barang/jasa umum
    private const SATUAN = 'UM.0021';             // satuan "Unit/Piece"

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    /** @return array{nitku:?string} */
    public function settings(): array
    {
        $r = DB::table('ctas_settings')->where('company_id', $this->current->id())->first();

        return ['nitku' => $r->nitku ?? null];
    }

    public function saveSettings(?string $nitku): void
    {
        $nitku = $nitku !== null ? preg_replace('/\D/', '', $nitku) : null;
        if ($nitku !== null && $nitku !== '' && strlen($nitku) !== 22) {
            throw new DomainException('NITKU harus 22 digit (NPWP 16 digit + 6 digit kode cabang).');
        }
        $now = now();
        $row = DB::table('ctas_settings')->where('company_id', $this->current->id())->first();
        if ($row) {
            DB::table('ctas_settings')->where('id', $row->id)->update(['nitku' => $nitku ?: null, 'updated_at' => $now]);
        } else {
            DB::table('ctas_settings')->insert(['company_id' => $this->current->id(), 'nitku' => $nitku ?: null, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    /** NPWP -> TIN 16 digit; NPWP lama 15 digit diberi awalan 0. Null bila tidak valid. */
    public function tin(?string $npwp): ?string
    {
        $d = preg_replace('/\D/', '', (string) $npwp);
        if (strlen($d) === 15) {
            $d = '0' . $d;
        }

        return strlen($d) === 16 ? $d : null;
    }

    /** @return array{nama:string, alamat:?string, tin:?string, nitku:?string} */
    public function seller(): array
    {
        $c = DB::table('companies')->where('id', $this->current->id())->first(['nama', 'npwp', 'alamat']);
        $tin = $this->tin($c->npwp ?? null);
        $nitku = $this->settings()['nitku'] ?: ($tin ? $tin . '000000' : null);

        return ['nama' => (string) ($c->nama ?? ''), 'alamat' => $c->alamat ?? null, 'tin' => $tin, 'nitku' => $nitku];
    }

    /**
     * Faktur posted ber-PPN pada rentang tanggal, lengkap dengan hasil pemeriksaan.
     * 'masalah' = menghalangi ekspor; 'peringatan' = boleh diekspor tetapi perlu dicek.
     *
     * @return Collection<int, object>
     */
    public function invoices(?string $dari = null, ?string $sampai = null, ?array $ids = null): Collection
    {
        $cid = $this->current->id();
        $seller = $this->seller();

        $inv = DB::table('sales_invoices as i')
            ->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 'i.contact_id')->on('k.company_id', '=', 'i.company_id'))
            ->where('i.company_id', $cid)->where('i.status', 'posted')->where('i.total_pajak', '>', 0)
            ->when($dari, fn ($q, $v) => $q->where('i.tanggal', '>=', $v))
            ->when($sampai, fn ($q, $v) => $q->where('i.tanggal', '<=', $v))
            ->when($ids !== null, fn ($q) => $q->whereIn('i.id', $ids))
            ->orderBy('i.tanggal')->orderBy('i.id')->limit(500)
            ->get(['i.id', 'i.nomor', 'i.tanggal', 'i.dpp', 'i.total_pajak', 'k.nama as pembeli', 'k.npwp as pembeli_npwp', 'k.alamat as pembeli_alamat', 'k.email as pembeli_email']);

        $lines = $this->lines($inv->pluck('id')->all());

        return $inv->map(function ($i) use ($lines, $seller) {
            $masalah = [];
            $peringatan = [];
            if (! $seller['tin']) {
                $masalah[] = 'NPWP perusahaan belum diisi/tidak valid (15 atau 16 digit).';
            }
            if (! $this->tin($i->pembeli_npwp)) {
                $masalah[] = 'NPWP pelanggan kosong/tidak valid.';
            }
            $baris = $lines[$i->id] ?? [];
            if ($baris === []) {
                $masalah[] = 'Faktur tidak punya baris barang/jasa.';
            }
            $hitung = array_sum(array_map(fn ($b) => $b['vat'], $baris));
            if ($baris !== [] && abs($hitung - (float) $i->total_pajak) > 1) {
                $peringatan[] = 'PPN hasil hitung ' . number_format($hitung, 0, ',', '.') . ' berbeda dari PPN faktur ' . number_format((float) $i->total_pajak, 0, ',', '.') . '.';
            }
            $i->baris = $baris;
            $i->ppn_hitung = $hitung;
            $i->masalah = $masalah;
            $i->peringatan = $peringatan;
            $i->siap = $masalah === [];

            return $i;
        });
    }

    /** @return array<int, list<array<string,mixed>>> baris per faktur, sudah dihitung DPP, DPP nilai lain, dan PPN. */
    private function lines(array $invoiceIds): array
    {
        if ($invoiceIds === []) {
            return [];
        }
        $cid = $this->current->id();
        $rows = DB::table('sales_invoices_lines as l')
            ->leftJoin('tax_codes as t', fn ($j) => $j->on('t.id', '=', 'l.tax_code_id')->on('t.company_id', '=', 'l.company_id'))
            ->where('l.company_id', $cid)->whereIn('l.sales_invoice_id', $invoiceIds)
            ->orderBy('l.sales_invoice_id')->orderBy('l.line_no')
            ->get(['l.sales_invoice_id', 'l.item_id', 'l.deskripsi', 'l.qty', 'l.harga', 'l.diskon_persen', 'l.jumlah', 't.tarif', 't.dpp_pembilang', 't.dpp_penyebut']);

        $out = [];
        foreach ($rows as $r) {
            $qty = (float) $r->qty;
            $harga = (float) $r->harga;
            $dpp = (float) $r->jumlah;                                 // jumlah baris sesudah diskon baris
            $diskon = max(0.0, round($qty * $harga - $dpp, 2));
            $rate = (float) ($r->tarif ?? 0);                          // 0.12 = 12%
            $pemb = (int) ($r->dpp_pembilang ?: 1);
            $peny = (int) ($r->dpp_penyebut ?: 1);
            $lain = $pemb < $peny ? round($dpp * $pemb / $peny) : 0.0; // DPP nilai lain (mis. 11/12)
            $dasar = $lain > 0 ? $lain : $dpp;
            $out[$r->sales_invoice_id][] = [
                'opt' => $r->item_id ? 'A' : 'B',                      // A = barang, B = jasa
                'nama' => trim((string) ($r->deskripsi ?: 'Barang/Jasa')),
                'harga' => $harga, 'qty' => $qty, 'diskon' => $diskon,
                'dpp' => round($dpp), 'dpp_lain' => $lain,
                'rate' => round($rate * 100, 2),
                'vat' => round($dasar * $rate),
            ];
        }

        return $out;
    }

    /**
     * Susun XML untuk faktur terpilih. Menolak seluruhnya bila ada faktur yang belum lengkap, supaya berkas yang
     * diunggah selalu utuh.
     */
    public function xml(array $ids, User $user): string
    {
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $rows = $this->invoices(null, null, $ids);
        if ($rows->isEmpty()) {
            throw new DomainException('Tidak ada faktur yang bisa diekspor (harus berstatus posted dan memiliki PPN).');
        }
        if ($rows->count() !== count($ids)) {
            throw new DomainException('Ada faktur terpilih yang tidak ditemukan, belum posted, atau tidak memiliki PPN.');
        }
        $salah = $rows->filter(fn ($r) => ! $r->siap);
        if ($salah->isNotEmpty()) {
            throw new DomainException('Faktur belum lengkap: ' . $salah->map(fn ($r) => ($r->nomor ?: '#' . $r->id) . ' (' . $r->masalah[0] . ')')->implode('; '));
        }

        $seller = $this->seller();
        $w = new XMLWriter();
        $w->openMemory();
        $w->setIndent(true);
        $w->startDocument('1.0', 'UTF-8');
        $w->startElement('TaxInvoiceBulk');
        $w->writeAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $w->writeAttribute('xsi:noNamespaceSchemaLocation', 'TaxInvoice.xsd');
        $w->writeElement('TIN', $seller['tin']);
        $w->startElement('ListOfTaxInvoice');

        foreach ($rows as $r) {
            $dpl = collect($r->baris)->contains(fn ($b) => $b['dpp_lain'] > 0);
            $tin = $this->tin($r->pembeli_npwp);
            $w->startElement('TaxInvoice');
            $w->writeElement('TaxInvoiceDate', substr((string) $r->tanggal, 0, 10));
            $w->writeElement('TaxInvoiceOpt', 'Normal');
            $w->writeElement('TrxCode', $dpl ? '04' : '01');
            $w->writeElement('AddInfo', '');
            $w->writeElement('CustomDoc', '');
            $w->writeElement('CustomDocMonthYear', '');
            $w->writeElement('RefDesc', (string) $r->nomor);
            $w->writeElement('FacilityStamp', '');
            $w->writeElement('SellerIDTKU', $seller['nitku']);
            $w->writeElement('BuyerTin', $tin);
            $w->writeElement('BuyerDocument', 'TIN');
            $w->writeElement('BuyerCountry', 'IDN');
            $w->writeElement('BuyerDocumentNumber', '');
            $w->writeElement('BuyerName', (string) $r->pembeli);
            $w->writeElement('BuyerAdress', (string) $r->pembeli_alamat);
            $w->writeElement('BuyerEmail', (string) $r->pembeli_email);
            $w->writeElement('BuyerIDTKU', $tin . '000000');
            $w->startElement('ListOfGoodService');
            foreach ($r->baris as $b) {
                $w->startElement('GoodService');
                $w->writeElement('Opt', $b['opt']);
                $w->writeElement('Code', self::KODE_BARANG_JASA);
                $w->writeElement('Name', $b['nama']);
                $w->writeElement('Unit', self::SATUAN);
                $w->writeElement('Price', $this->n($b['harga']));
                $w->writeElement('Qty', $this->n($b['qty']));
                $w->writeElement('TotalDiscount', $this->n($b['diskon']));
                $w->writeElement('TaxBase', $this->n($b['dpp']));
                $w->writeElement('OtherTaxBase', $this->n($b['dpp_lain']));
                $w->writeElement('VATRate', $this->n($b['rate']));
                $w->writeElement('VAT', $this->n($b['vat']));
                $w->writeElement('STLGRate', '0');
                $w->writeElement('STLG', '0');
                $w->endElement();
            }
            $w->endElement(); // ListOfGoodService
            $w->endElement(); // TaxInvoice
        }

        $w->endElement(); // ListOfTaxInvoice
        $w->endElement(); // TaxInvoiceBulk
        $w->endDocument();

        $this->audit->log('ctas_export', (int) $this->current->id(), 'export', null, ['jumlah' => $rows->count(), 'nomor' => $rows->pluck('nomor')->take(50)->all()], null, null, (int) $user->getKey());

        return $w->outputMemory();
    }

    /** Angka tanpa pecahan tak berguna: 100000 bukan 100000.0000. */
    private function n(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, '.', ''), '0'), '.') ?: '0';
    }
}
