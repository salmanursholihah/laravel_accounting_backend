<?php

namespace App\Services\Accounting\DocumentLinks;

use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Data tambahan halaman show dokumen (Tahap 7): tab Jurnal, Dokumen Terkait, Pembayaran, Riwayat,
 * serta daftar penghalang Void. Hanya membaca; semua query difilter company_id perusahaan aktif.
 */
class DocumentDetailService
{
    private const LABEL = [
        'sales_quotation' => 'Penawaran Penjualan', 'sales_order' => 'Pesanan Penjualan', 'sales_delivery' => 'Pengiriman Pesanan',
        'sales_down_payment' => 'Uang Muka Penjualan', 'sales_invoice' => 'Faktur Penjualan', 'sales_receipt' => 'Penerimaan Penjualan',
        'sales_return' => 'Retur Penjualan', 'purchase_order' => 'Pesanan Pembelian', 'goods_receipt' => 'Penerimaan Barang',
        'purchase_down_payment' => 'Uang Muka Pembelian', 'purchase_invoice' => 'Faktur Pembelian', 'purchase_payment' => 'Pembayaran Pembelian',
        'purchase_return' => 'Retur Pembelian',
    ];

    public function __construct(private CurrentCompany $current, private DocumentLinkService $links)
    {
    }

    /** Semua data tab sekaligus. Kunci: journals, related, payments, show_payments, history, blockers. */
    public function detail(string $docType, int $docId, bool $withBlockers = false): array
    {
        return [
            'journals' => $this->journals($docType, $docId),
            'related' => $this->related($docType, $docId),
            'payments' => $this->payments($docType, $docId),
            'show_payments' => in_array($docType, ['sales_invoice', 'purchase_invoice'], true),
            'history' => $this->history($docType, $docId),
            'blockers' => $withBlockers ? $this->blockers($docType, $docId) : [],
        ];
    }

    /** Penghalang void: dokumen turunan aktif (bukan Void), lengkap dengan label dan tautan. */
    public function blockers(string $docType, int $docId): array
    {
        return array_map(fn (array $b) => $b + [
            'label' => self::LABEL[$b['doc_type']] ?? $b['doc_type'],
            'url' => $this->urlFor($b['doc_type'], (int) $b['doc_id']),
        ], $this->links->activeDescendants($docType, $docId));
    }

    /** @return list<array> */
    public function journals(string $docType, int $docId): array
    {
        $cid = $this->current->id();
        $rows = DB::table('journals')->where('company_id', $cid)->where('source_type', $docType)->where('source_id', $docId)
            ->orderBy('tanggal')->orderBy('id')->get(['id', 'nomor', 'tanggal', 'tipe', 'memo', 'reversed_of_id']);
        if ($rows->isEmpty()) {
            return [];
        }

        $reversed = DB::table('journals')->where('company_id', $cid)->whereIn('reversed_of_id', $rows->pluck('id'))->pluck('reversed_of_id')->flip();
        $lines = DB::table('journal_lines as l')
            ->join('accounts as a', function ($j) {
                $j->on('a.id', '=', 'l.account_id')->on('a.company_id', '=', 'l.company_id');
            })
            ->where('l.company_id', $cid)->whereIn('l.journal_id', $rows->pluck('id'))
            ->orderBy('l.journal_id')->orderBy('l.line_no')
            ->get(['l.journal_id', 'a.kode', 'a.nama', 'l.debit', 'l.kredit', 'l.memo'])->groupBy('journal_id');

        return $rows->map(fn ($j) => [
            'nomor' => $j->nomor, 'tanggal' => Carbon::parse($j->tanggal)->format('d/m/Y'), 'tipe' => $j->tipe, 'memo' => $j->memo,
            'pembalik' => $j->reversed_of_id !== null, 'dibalik' => $reversed->has($j->id),
            'lines' => ($lines[$j->id] ?? collect())->map(fn ($l) => [
                'akun' => $l->kode . ' ' . $l->nama, 'debit' => (float) $l->debit, 'kredit' => (float) $l->kredit, 'memo' => $l->memo,
            ])->all(),
        ])->all();
    }

    /** @return array{asal:list<array>, turunan:list<array>} */
    public function related(string $docType, int $docId): array
    {
        $cid = $this->current->id();
        $up = DB::table('document_links')->where('company_id', $cid)->where('target_type', $docType)->where('target_id', $docId)
            ->get(['source_type as t', 'source_id as i']);
        $down = DB::table('document_links')->where('company_id', $cid)->where('source_type', $docType)->where('source_id', $docId)
            ->get(['target_type as t', 'target_id as i']);

        return ['asal' => $this->describe($up), 'turunan' => $this->describe($down)];
    }

    /** @return list<array> */
    public function payments(string $docType, int $docId): array
    {
        $cid = $this->current->id();
        if ($docType === 'sales_invoice') {
            [$alloc, $head, $fk, $fkDoc, $type] = ['sales_receipt_allocations', 'sales_receipts', 'sales_receipt_id', 'sales_invoice_id', 'sales_receipt'];
        } elseif ($docType === 'purchase_invoice') {
            [$alloc, $head, $fk, $fkDoc, $type] = ['purchase_payment_allocations', 'purchase_payments', 'purchase_payment_id', 'purchase_invoice_id', 'purchase_payment'];
        } else {
            return [];
        }

        return DB::table("{$alloc} as a")
            ->join("{$head} as h", function ($j) use ($fk) {
                $j->on('h.id', '=', "a.{$fk}")->on('h.company_id', '=', 'a.company_id');
            })
            ->where('a.company_id', $cid)->where("a.{$fkDoc}", $docId)->orderBy('h.tanggal')->orderBy('h.id')
            ->get(['h.id', 'h.nomor', 'h.tanggal', 'h.status', 'a.nominal_dialokasikan'])
            ->map(fn ($r) => [
                'nomor' => $r->nomor ?: '(belum bernomor)', 'tanggal' => Carbon::parse($r->tanggal)->format('d/m/Y'),
                'status' => $r->status, 'nominal' => (float) $r->nominal_dialokasikan, 'url' => $this->urlFor($type, (int) $r->id),
            ])->all();
    }

    /** @return list<array{waktu:string, user:string, aksi:string, alasan:?string}> */
    public function history(string $docType, int $docId): array
    {
        return DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->where('a.company_id', $this->current->id())->where('a.entity_type', $docType)->where('a.entity_id', $docId)
            ->orderBy('a.id')->get(['a.created_at', 'u.name as user', 'a.aksi', 'a.alasan'])
            ->map(fn ($r) => [
                'waktu' => Carbon::parse($r->created_at, 'UTC')->timezone('Asia/Jakarta')->format('d/m/Y H:i'),
                'user' => $r->user ?: 'Sistem', 'aksi' => $r->aksi, 'alasan' => $r->alasan,
            ])->all();
    }

    /** Alamat halaman show sebuah dokumen, atau null bila tidak ada layar web untuknya. */
    public function urlFor(string $docType, int $id): ?string
    {
        foreach (["web.trade.{$docType}.show", "web.alloc.{$docType}.show", "web.stockdoc.{$docType}.show", "web.docs.{$docType}.show"] as $name) {
            if (Route::has($name)) {
                return route($name, $id);
            }
        }

        return null;
    }

    private function describe($links): array
    {
        $cid = $this->current->id();
        $out = [];
        foreach ($links->unique(fn ($l) => $l->t . ':' . $l->i) as $l) {
            $table = DocumentLinkService::TABLES[$l->t] ?? null;
            if ($table === null) {
                continue;
            }
            $row = DB::table($table)->where('company_id', $cid)->where('id', $l->i)->first(['nomor', 'status', 'tanggal']);
            if (! $row) {
                continue;
            }
            $out[] = [
                'label' => self::LABEL[$l->t] ?? $l->t, 'nomor' => $row->nomor ?: '(belum bernomor)', 'status' => $row->status,
                'tanggal' => Carbon::parse($row->tanggal)->format('d/m/Y'), 'url' => $this->urlFor($l->t, (int) $l->i),
            ];
        }

        return $out;
    }
}
