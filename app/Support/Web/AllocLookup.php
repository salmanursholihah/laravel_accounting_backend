<?php

namespace App\Support\Web;

use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Facades\DB;

/** Pilihan khusus formulir dokumen alokasi: faktur terbuka (untuk alokasi) dan pesanan berjalan (untuk uang muka). */
final class AllocLookup
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** Faktur Posted dengan sisa tagihan, urut jatuh tempo. @return list<array{id:int,contact_id:int,nomor:string,sisa:string,jatuh_tempo:?string}> */
    public function openInvoices(string $table): array
    {
        return DB::table($table)->where('company_id', $this->current->id())->where('status', 'posted')->where('sisa_tagihan', '>', 0)
            ->orderByRaw('COALESCE(jatuh_tempo, tanggal)')->orderBy('id')->limit(1000)->get(['id', 'nomor', 'contact_id', 'sisa_tagihan', 'jatuh_tempo', 'tanggal'])
            ->map(fn ($r) => [
                'id' => (int) $r->id, 'contact_id' => (int) $r->contact_id, 'nomor' => (string) ($r->nomor ?: '#' . $r->id),
                'sisa' => rtrim(rtrim((string) $r->sisa_tagihan, '0'), '.'), 'jatuh_tempo' => (string) ($r->jatuh_tempo ?? $r->tanggal),
            ])->all();
    }

    /** Pesanan Open/Sebagian. @return array<int,string> */
    public function openOrders(string $table): array
    {
        return DB::table($table)->where('company_id', $this->current->id())->whereIn('status', ['open', 'partial'])
            ->orderByDesc('id')->limit(300)->get(['id', 'nomor'])
            ->mapWithKeys(fn ($r) => [(int) $r->id => (string) ($r->nomor ?: '#' . $r->id)])->all();
    }

    /** Nomor faktur untuk tampilan rincian alokasi. @return array<int,string> */
    public function invoiceNumbers(string $table, array $ids): array
    {
        if (! $ids) {
            return [];
        }

        return DB::table($table)->where('company_id', $this->current->id())->whereIn('id', $ids)->pluck('nomor', 'id')->map(fn ($n) => (string) $n)->all();
    }
}
