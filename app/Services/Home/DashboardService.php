<?php

namespace App\Services\Home;

use App\Models\User;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Data Beranda (meniru prototipe terpadu): KPI per role, grafik 12 bulan, umur piutang, barang terlaris, dan daftar
 * "perlu perhatian". Semua angka dihitung dari data perusahaan aktif; bagian yang butuh hak 'view' fitur tertentu
 * hanya dihitung bila pengguna berhak, supaya Beranda tidak membuka angka yang tidak boleh dilihat.
 */
class DashboardService
{
    /** role => [judul, fitur yang harus boleh dilihat] */
    public const ROLES = [
        'Owner' => ['Posisi keuangan perusahaan hari ini', 'jurnal_umum'],
        'Kasir' => ['Aktivitas penjualan hari ini', 'faktur_penjualan'],
        'Gudang' => ['Pergerakan stok dan pengiriman', 'barang_stok_minimum'],
        'Akuntan' => ['Pembukuan dan penutupan periode', 'jurnal_umum'],
        'Purchasing' => ['Pengadaan dan tagihan pemasok', 'faktur_pembelian'],
    ];

    public function __construct(private CurrentCompany $current, private PermissionChecker $checker)
    {
    }

    /** @return list<string> role (tab) yang boleh dilihat pengguna. */
    public function rolesFor(User $user): array
    {
        return array_values(array_filter(array_keys(self::ROLES), fn (string $r) => $this->checker->can($user, self::ROLES[$r][1], 'view')));
    }

    /** Role bawaan: sama dengan role pengguna di perusahaan bila ada tabnya, kalau tidak tab pertama yang boleh. */
    public function defaultRole(array $boleh, ?string $roleAktif): ?string
    {
        $peta = ['owner' => 'Owner', 'admin' => 'Owner', 'akuntan' => 'Akuntan', 'kasir' => 'Kasir', 'gudang' => 'Gudang', 'purchasing' => 'Purchasing'];
        $pilih = $peta[strtolower((string) $roleAktif)] ?? null;

        return ($pilih && in_array($pilih, $boleh, true)) ? $pilih : ($boleh[0] ?? null);
    }

    /** @return array<string,mixed> */
    public function build(User $user, string $role): array
    {
        $cid = $this->current->id();
        $now = Carbon::now('Asia/Jakarta');
        $bolehJual = $this->checker->can($user, 'faktur_penjualan', 'view');
        $bolehBeli = $this->checker->can($user, 'faktur_pembelian', 'view');

        return [
            'role' => $role,
            'sub' => self::ROLES[$role][0],
            'bulan' => $now->locale('id')->translatedFormat('F Y'),
            'kpi' => $this->kpi($role, $cid, $now),
            'perhatian' => $this->perhatian($role, $cid, $now, $user),
            'grafik' => ($bolehJual || $bolehBeli) ? $this->grafik($cid, $now, $bolehJual, $bolehBeli) : null,
            'umur' => $bolehJual ? $this->umurPiutang($cid, $now) : null,
            'terlaris' => $bolehJual ? $this->terlaris($cid, $now) : null,
        ];
    }

    /** "Rp 245,0 jt", "Rp 1,2 M", atau angka penuh bila di bawah sejuta. */
    public static function rp(float $n): string
    {
        $a = abs($n);
        $s = $n < 0 ? '-' : '';
        if ($a >= 1_000_000_000) {
            return $s . 'Rp ' . number_format($a / 1_000_000_000, 1, ',', '.') . ' M';
        }
        if ($a >= 1_000_000) {
            return $s . 'Rp ' . number_format($a / 1_000_000, 1, ',', '.') . ' jt';
        }

        return $s . 'Rp ' . number_format($a, 0, ',', '.');
    }

    /** @return list<array{0:string,1:string,2:string,3:string}> [judul, nilai, keterangan, warna] */
    private function kpi(string $role, int $cid, Carbon $now): array
    {
        $hari = $now->toDateString();
        $n = fn (float|int $v) => number_format((float) $v, 0, ',', '.');

        return match ($role) {
            'Owner' => (function () use ($cid, $now) {
                $kas = $this->saldoKas($cid);
                $pi = $this->tagihan('sales_invoices', $cid, $now);
                $ut = $this->tagihan('purchase_invoices', $cid, $now);
                $ini = $this->laba($cid, $now->copy()->startOfMonth(), $now);
                $lalu = $this->laba($cid, $now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth());
                $ban = $lalu != 0.0 ? sprintf('%+d%% dari bulan lalu', round(($ini - $lalu) / abs($lalu) * 100)) : 'Belum ada pembanding bulan lalu';

                return [
                    ['Kas dan bank', self::rp($kas), 'Total semua rekening kas/bank', 'var(--pri)'],
                    ['Piutang', self::rp($pi['total']), $pi['lewat'] . ' faktur jatuh tempo', 'var(--ac)'],
                    ['Utang', self::rp($ut['total']), $ut['minggu'] . ' jatuh tempo minggu ini', 'var(--m)'],
                    ['Laba bulan ini', self::rp($ini), $ban, 'var(--t)'],
                ];
            })(),
            'Kasir' => (function () use ($cid, $hari, $n) {
                $jual = DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'posted')->whereDate('tanggal', $hari)
                    ->selectRaw('COALESCE(SUM(total),0) as t, COUNT(*) as c')->first();
                $blm = DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'posted')->where('sisa_tagihan', '>', 0)
                    ->selectRaw('COALESCE(SUM(sisa_tagihan),0) as t, COUNT(*) as c')->first();
                $kas = DB::table('sales_receipts')->where('company_id', $cid)->where('status', 'posted')->whereDate('tanggal', $hari)
                    ->selectRaw('COALESCE(SUM(total),0) as t, COUNT(*) as c')->first();
                $draft = DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'draft')->count();

                return [
                    ['Penjualan hari ini', self::rp((float) $jual->t), $n($jual->c) . ' transaksi', 'var(--pri)'],
                    ['Faktur belum dibayar', $n($blm->c), self::rp((float) $blm->t), 'var(--ac)'],
                    ['Kas diterima', self::rp((float) $kas->t), $n($kas->c) . ' penerimaan', 'var(--t)'],
                    ['Draft tersimpan', $n($draft), 'Belum diposting', 'var(--m)'],
                ];
            })(),
            'Gudang' => (function () use ($cid, $n) {
                $barang = DB::table('items')->where('company_id', $cid)->where('tipe', 'barang')->where('is_aktif', true)->count();
                $gudang = DB::table('warehouses')->where('company_id', $cid)->where('is_aktif', true)->count();
                $tipis = $this->jumlahStokMenipis($cid);
                $kirim = DB::table('sales_deliveries')->where('company_id', $cid)->whereIn('status', ['open', 'partial'])->count();
                $telat = DB::table('sales_deliveries')->where('company_id', $cid)->whereIn('status', ['open', 'partial'])->where('tanggal', '<', Carbon::now('Asia/Jakarta')->subDays(3)->toDateString())->count();
                $opname = DB::table('stock_opname_orders')->where('company_id', $cid)->where('status', 'berjalan')->count();

                return [
                    ['Barang aktif', $n($barang), $n($gudang) . ' gudang', 'var(--pri)'],
                    ['Stok menipis', $n($tipis), 'Di bawah minimum', 'var(--bad)'],
                    ['Pengiriman tertunda', $n($kirim), $n($telat) . ' lebih dari 3 hari', 'var(--ac)'],
                    ['Opname berjalan', $n($opname), $opname > 0 ? 'Menunggu hasil' : 'Tidak ada', 'var(--l)'],
                ];
            })(),
            'Akuntan' => (function () use ($cid, $n) {
                $draft = 0;
                foreach (['sales_invoices', 'purchase_invoices', 'sales_receipts'] as $t) {
                    $draft += DB::table($t)->where('company_id', $cid)->where('status', 'draft')->count();
                }
                $rekon = DB::table('bank_reconciliations')->where('company_id', $cid)->where('status', 'berjalan')->count();
                $setuju = DB::table('approval_requests')->where('company_id', $cid)->where('status', 'pending')->count();
                $selisih = DB::table('journal_lines')->where('company_id', $cid)->selectRaw('COALESCE(SUM(debit),0) - COALESCE(SUM(kredit),0) as s')->value('s');

                return [
                    ['Draft belum diposting', $n($draft), 'Faktur dan penerimaan', 'var(--m)'],
                    ['Rekonsiliasi berjalan', $n($rekon), $rekon > 0 ? 'Belum selesai' : 'Tidak ada', 'var(--ac)'],
                    ['Menunggu persetujuan', $n($setuju), 'Penyesuaian dan void', 'var(--l)'],
                    ['Selisih neraca saldo', self::rp((float) $selisih), abs((float) $selisih) < 0.005 ? 'Seimbang' : 'Periksa jurnal', 'var(--t)'],
                ];
            })(),
            default => (function () use ($cid, $now, $n) {
                $po = DB::table('purchase_orders')->where('company_id', $cid)->whereIn('status', ['open', 'partial'])->count();
                $sebagian = DB::table('purchase_orders')->where('company_id', $cid)->where('status', 'partial')->count();
                $ut = $this->tagihan('purchase_invoices', $cid, $now);
                $draft = DB::table('purchase_invoices')->where('company_id', $cid)->where('status', 'draft')->count();

                return [
                    ['PO berjalan', $n($po), $n($sebagian) . ' sebagian diterima', 'var(--pri)'],
                    ['Tagihan jatuh tempo', self::rp($ut['total_lewat']), $ut['minggu'] . ' jatuh tempo minggu ini', 'var(--ac)'],
                    ['Stok di bawah minimum', $n($this->jumlahStokMenipis($cid)), 'Perlu PO', 'var(--bad)'],
                    ['Faktur beli draft', $n($draft), 'Belum diposting', 'var(--m)'],
                ];
            })(),
        };
    }

    /** @return list<array{0:string,1:string,2:?string}> [teks, label, nama route] */
    private function perhatian(string $role, int $cid, Carbon $now, ?User $user = null): array
    {
        $pi = $this->tagihan('sales_invoices', $cid, $now);
        $ut = $this->tagihan('purchase_invoices', $cid, $now);
        $tipis = $this->jumlahStokMenipis($cid);
        // Sama dengan lonceng dan tab "Menunggu saya" di Kotak Persetujuan (bukan semua pengajuan perusahaan).
        $setuju = $user ? app(\App\Support\Web\ApprovalBadge::class)->waiting($user) : 0;
        $rekon = DB::table('bank_reconciliations')->where('company_id', $cid)->where('status', 'berjalan')->count();
        $draftJual = DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'draft')->count();
        $draftBeli = DB::table('purchase_invoices')->where('company_id', $cid)->where('status', 'draft')->count();
        $kirim = DB::table('sales_deliveries')->where('company_id', $cid)->whereIn('status', ['open', 'partial'])->count();

        $semua = match ($role) {
            'Owner' => [
                [$pi['lewat'], $pi['lewat'] . ' faktur penjualan jatuh tempo', 'Piutang', 'web.trade.sales_invoice.index'],
                [$ut['lewat'], $ut['lewat'] . ' faktur pembelian jatuh tempo', 'Utang', 'web.trade.purchase_invoice.index'],
                [$tipis, $tipis . ' barang di bawah stok minimum', 'Persediaan', 'web.stock.min-stock.index'],
                [$setuju, $setuju . ' menunggu persetujuan', 'Persetujuan', 'web.approvals.index'],
            ],
            'Kasir' => [
                [$draftJual, $draftJual . ' draft faktur belum diposting', 'Penjualan', 'web.trade.sales_invoice.index'],
                [$pi['lewat'], $pi['lewat'] . ' faktur pelanggan lewat jatuh tempo', 'Piutang', 'web.trade.sales_invoice.index'],
            ],
            'Gudang' => [
                [$tipis, $tipis . ' barang di bawah stok minimum', 'Stok minimum', 'web.stock.min-stock.index'],
                [$kirim, $kirim . ' pesanan menunggu dikirim', 'Pengiriman', 'web.trade.sales_delivery.index'],
            ],
            'Akuntan' => [
                [$rekon, $rekon . ' rekonsiliasi bank belum selesai', 'Kas dan bank', 'web.cashbank.recon.index'],
                [$setuju, $setuju . ' menunggu persetujuan', 'Persetujuan', 'web.approvals.index'],
                [$draftJual + $draftBeli, ($draftJual + $draftBeli) . ' draft faktur belum diposting', 'Penjualan/Pembelian', 'web.trade.sales_invoice.index'],
            ],
            default => [
                [$tipis, $tipis . ' barang di bawah stok minimum', 'Persediaan', 'web.stock.min-stock.index'],
                [$ut['minggu'], $ut['minggu'] . ' tagihan pemasok jatuh tempo minggu ini', 'Utang', 'web.trade.purchase_invoice.index'],
                [$draftBeli, $draftBeli . ' faktur beli draft', 'Pembelian', 'web.trade.purchase_invoice.index'],
            ],
        };

        return array_values(array_map(fn ($r) => [$r[1], $r[2], $r[3]], array_filter($semua, fn ($r) => $r[0] > 0)));
    }

    /** @return array{bulan:list<string>, jual:list<float>, beli:list<float>} 12 bulan terakhir (DPP, faktur posted). */
    private function grafik(int $cid, Carbon $now, bool $jual, bool $beli): array
    {
        $awal = $now->copy()->startOfMonth()->subMonths(11);
        $kunci = [];
        $label = [];
        for ($i = 0; $i < 12; $i++) {
            $m = $awal->copy()->addMonths($i);
            $kunci[] = $m->format('Y-m');
            $label[] = $m->locale('id')->translatedFormat('M');
        }
        $ambil = function (string $tabel) use ($cid, $awal, $kunci) {
            $r = DB::table($tabel)->where('company_id', $cid)->where('status', 'posted')->where('tanggal', '>=', $awal->toDateString())
                ->selectRaw("DATE_FORMAT(tanggal, '%Y-%m') as b, SUM(dpp) as t")->groupBy('b')->pluck('t', 'b');

            return array_map(fn ($k) => (float) ($r[$k] ?? 0), $kunci);
        };

        return [
            'bulan' => $label,
            'jual' => $jual ? $ambil('sales_invoices') : array_fill(0, 12, 0.0),
            'beli' => $beli ? $ambil('purchase_invoices') : array_fill(0, 12, 0.0),
            'tampil_jual' => $jual,
            'tampil_beli' => $beli,
        ];
    }

    /** @return list<array{0:string,1:float,2:string}> [label, nilai, warna] */
    private function umurPiutang(int $cid, Carbon $now): array
    {
        $h = $now->toDateString();
        $r = DB::table('sales_invoices')->where('company_id', $cid)->where('status', 'posted')->where('sisa_tagihan', '>', 0)
            ->selectRaw('COALESCE(SUM(CASE WHEN jatuh_tempo IS NULL OR jatuh_tempo >= ? THEN sisa_tagihan ELSE 0 END),0) as a,
                         COALESCE(SUM(CASE WHEN jatuh_tempo < ? AND DATEDIFF(?, jatuh_tempo) <= 30 THEN sisa_tagihan ELSE 0 END),0) as b,
                         COALESCE(SUM(CASE WHEN jatuh_tempo < ? AND DATEDIFF(?, jatuh_tempo) BETWEEN 31 AND 90 THEN sisa_tagihan ELSE 0 END),0) as c,
                         COALESCE(SUM(CASE WHEN jatuh_tempo < ? AND DATEDIFF(?, jatuh_tempo) > 90 THEN sisa_tagihan ELSE 0 END),0) as d', [$h, $h, $h, $h, $h, $h, $h])->first();

        return [
            ['Belum jatuh tempo', (float) $r->a, 'var(--t)'],
            ['1–30 hari', (float) $r->b, 'var(--ac)'],
            ['31–90 hari', (float) $r->c, 'var(--k)'],
            ['Lebih dari 90 hari', (float) $r->d, 'var(--bad)'],
        ];
    }

    /** @return list<array{0:string,1:float}> [nama barang, qty terjual bulan ini] */
    private function terlaris(int $cid, Carbon $now): array
    {
        return DB::table('sales_invoices_lines as l')
            ->join('sales_invoices as i', fn ($j) => $j->on('i.id', '=', 'l.sales_invoice_id')->on('i.company_id', '=', 'l.company_id'))
            ->join('items as b', fn ($j) => $j->on('b.id', '=', 'l.item_id')->on('b.company_id', '=', 'l.company_id'))
            ->where('l.company_id', $cid)->where('i.status', 'posted')->where('i.tanggal', '>=', $now->copy()->startOfMonth()->toDateString())
            ->selectRaw('b.nama as nama, SUM(l.qty) as qty')->groupBy('l.item_id', 'b.nama')->orderByDesc('qty')->limit(5)->get()
            ->map(fn ($r) => [(string) $r->nama, (float) $r->qty])->all();
    }

    private function saldoKas(int $cid): float
    {
        return (float) DB::table('journal_lines as l')
            ->join('accounts as a', fn ($j) => $j->on('a.id', '=', 'l.account_id')->on('a.company_id', '=', 'l.company_id'))
            ->where('l.company_id', $cid)->where('a.sub_tipe', 'cash_bank')
            ->selectRaw('COALESCE(SUM(l.debit - l.kredit),0) as s')->value('s');
    }

    /** @return array{total:float, lewat:int, total_lewat:float, minggu:int} */
    private function tagihan(string $tabel, int $cid, Carbon $now): array
    {
        $q = fn () => DB::table($tabel)->where('company_id', $cid)->where('status', 'posted')->where('sisa_tagihan', '>', 0);
        $h = $now->toDateString();

        return [
            'total' => (float) $q()->sum('sisa_tagihan'),
            'lewat' => (int) $q()->whereNotNull('jatuh_tempo')->where('jatuh_tempo', '<', $h)->count(),
            'total_lewat' => (float) $q()->whereNotNull('jatuh_tempo')->where('jatuh_tempo', '<', $h)->sum('sisa_tagihan'),
            'minggu' => (int) $q()->whereBetween('jatuh_tempo', [$h, $now->copy()->addDays(7)->toDateString()])->count(),
        ];
    }

    private function laba(int $cid, Carbon $dari, Carbon $sampai): float
    {
        $r = DB::table('journal_lines as l')
            ->join('accounts as a', fn ($j) => $j->on('a.id', '=', 'l.account_id')->on('a.company_id', '=', 'l.company_id'))
            ->where('l.company_id', $cid)->whereBetween('l.tanggal', [$dari->toDateString(), $sampai->toDateString()])
            ->whereIn('a.tipe', ['revenue', 'other_income', 'cogs', 'expense', 'other_expense'])
            ->selectRaw("COALESCE(SUM(CASE WHEN a.tipe IN ('revenue','other_income') THEN l.kredit - l.debit ELSE -(l.debit - l.kredit) END),0) as laba")->first();

        return (float) $r->laba;
    }

    private function jumlahStokMenipis(int $cid): int
    {
        return (int) DB::table('stock_balances')->where('company_id', $cid)->where('stok_minimum', '>', 0)
            ->whereColumn('qty_saldo', '<', 'stok_minimum')->distinct()->count('item_id');
    }
}
