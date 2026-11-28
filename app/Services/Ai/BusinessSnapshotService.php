<?php

namespace App\Services\Ai;

use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Ringkasan data usaha yang dikirim ke penyedia AI. Hanya angka agregat: tidak ada transaksi mentah, alamat, kontak, atau NPWP.
 * Nama pelanggan hanya ikut bila pemilik mengaktifkan 'kirim_nama'; selain itu diganti "Pelanggan A", "Pelanggan B", dan seterusnya.
 */
class BusinessSnapshotService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /** @return array<string,mixed> */
    public function build(bool $kirimNama = false): array
    {
        $cid = $this->current->id();
        $hariIni = Carbon::now('Asia/Jakarta');
        $awalBulan = $hariIni->copy()->startOfMonth();
        $awalBulanLalu = $awalBulan->copy()->subMonth();

        $penjualan = DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'posted')
            ->where('tanggal', '>=', $awalBulan->copy()->subMonths(5)->toDateString())
            ->selectRaw("DATE_FORMAT(tanggal, '%Y-%m') as bulan, COUNT(*) as jumlah_faktur, SUM(dpp) as dpp, SUM(total) as total")
            ->groupBy('bulan')->orderBy('bulan')->get()
            ->map(fn ($r) => ['bulan' => $r->bulan, 'jumlah_faktur' => (int) $r->jumlah_faktur, 'dpp' => (float) $r->dpp, 'total' => (float) $r->total])->all();

        $top = DB::table('sales_invoices as i')
            ->leftJoin('contacts as k', fn ($j) => $j->on('k.id', '=', 'i.contact_id')->on('k.company_id', '=', 'i.company_id'))
            ->where('i.company_id', $cid)->where('i.status', 'posted')->where('i.tanggal', '>=', $hariIni->copy()->startOfYear()->toDateString())
            ->selectRaw('k.nama as nama, SUM(i.dpp) as dpp')->groupBy('i.contact_id', 'k.nama')->orderByDesc('dpp')->limit(5)->get();
        $huruf = range('A', 'E');
        $pelangganTeratas = $top->values()->map(fn ($r, $n) => [
            'pelanggan' => $kirimNama ? ($r->nama ?: 'Tanpa nama') : 'Pelanggan ' . $huruf[$n],
            'dpp_tahun_ini' => (float) $r->dpp,
        ])->all();

        return [
            'tanggal_hari_ini' => $hariIni->toDateString(),
            'mata_uang' => 'IDR',
            'penjualan_6_bulan_terakhir' => $penjualan,
            'pelanggan_teratas_tahun_ini' => $pelangganTeratas,
            'piutang' => $this->tagihan('sales_invoices', $hariIni),
            'utang' => $this->tagihan('purchase_invoices', $hariIni),
            'laba_rugi' => [
                'bulan_ini' => $this->labaRugi($awalBulan, $hariIni),
                'bulan_lalu' => $this->labaRugi($awalBulanLalu, $awalBulan->copy()->subDay()),
            ],
            'saldo_kas_bank' => $this->kasBank(),
        ];
    }

    /** @return array{total_belum_lunas:float, jumlah_faktur:int, lewat_jatuh_tempo:float} */
    private function tagihan(string $tabel, Carbon $hariIni): array
    {
        $q = DB::table($tabel)->where('company_id', $this->current->id())->where('status', 'posted')->where('sisa_tagihan', '>', 0);
        $total = (clone $q)->selectRaw('COALESCE(SUM(sisa_tagihan),0) as s, COUNT(*) as n')->first();
        $lewat = (clone $q)->whereNotNull('jatuh_tempo')->where('jatuh_tempo', '<', $hariIni->toDateString())->sum('sisa_tagihan');

        return ['total_belum_lunas' => (float) $total->s, 'jumlah_faktur' => (int) $total->n, 'lewat_jatuh_tempo' => (float) $lewat];
    }

    /** @return array{pendapatan:float, beban:float, laba:float} dari jurnal (akun laba rugi) pada rentang tanggal. */
    private function labaRugi(Carbon $dari, Carbon $sampai): array
    {
        $r = DB::table('journal_lines as l')
            ->join('accounts as a', fn ($j) => $j->on('a.id', '=', 'l.account_id')->on('a.company_id', '=', 'l.company_id'))
            ->where('l.company_id', $this->current->id())
            ->whereBetween('l.tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->whereIn('a.tipe', ['revenue', 'other_income', 'cogs', 'expense', 'other_expense'])
            ->selectRaw("COALESCE(SUM(CASE WHEN a.tipe IN ('revenue','other_income') THEN l.kredit - l.debit ELSE 0 END),0) as pendapatan,
                         COALESCE(SUM(CASE WHEN a.tipe IN ('cogs','expense','other_expense') THEN l.debit - l.kredit ELSE 0 END),0) as beban")
            ->first();
        $pendapatan = (float) $r->pendapatan;
        $beban = (float) $r->beban;

        return ['pendapatan' => $pendapatan, 'beban' => $beban, 'laba' => $pendapatan - $beban];
    }

    /** @return list<array{akun:string, saldo:float}> */
    private function kasBank(): array
    {
        return DB::table('accounts as a')
            ->leftJoin('journal_lines as l', fn ($j) => $j->on('l.account_id', '=', 'a.id')->on('l.company_id', '=', 'a.company_id'))
            ->where('a.company_id', $this->current->id())->where('a.sub_tipe', 'cash_bank')
            ->selectRaw('a.nama as akun, COALESCE(SUM(l.debit - l.kredit),0) as saldo')->groupBy('a.id', 'a.nama')->orderBy('a.nama')->limit(20)->get()
            ->map(fn ($r) => ['akun' => $r->akun, 'saldo' => (float) $r->saldo])->all();
    }
}
