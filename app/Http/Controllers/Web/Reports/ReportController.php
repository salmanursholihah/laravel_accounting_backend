<?php

namespace App\Http\Controllers\Web\Reports;

use App\Http\Controllers\Controller;
use App\Services\Accounting\Ledger\AccountHistoryService;
use App\Services\Accounting\Reports\VatReturnService;
use App\Services\CashBank\History\BankHistoryService;
use App\Services\FixedAssets\Locations\AssetLocationService;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Audit\ActivityLogService;
use App\Services\Stock\Reports\StockReportService;
use App\Support\Web\LookupOptions;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Laporan panel Web (hanya baca): Daftar Laporan, Histori Akun, Histori Bank, Barang per Gudang, Aset per Lokasi, SPT PPN, Log Aktivitas, Log Aktivitas Jurnal.
 * Seluruh angka dihitung service laporan yang sama dengan API; controller ini hanya merangkai filter dan tampilan.
 */
class ReportController extends Controller
{
    public function index(Request $request, PermissionChecker $checker): View
    {
        $u = $request->user();
        $all = [
            ['Keuangan', 'Neraca', 'Aset, kewajiban, dan ekuitas per akhir periode.', 'web.reports.balance-sheet', 'laporan_keuangan', 'view'],
            ['Keuangan', 'Laba Rugi', 'Pendapatan, HPP, dan beban; bisa dibandingkan dengan periode lain.', 'web.reports.income-statement', 'laporan_keuangan', 'view'],
            ['Keuangan', 'Neraca Saldo', 'Saldo awal, mutasi, dan saldo akhir seluruh akun.', 'web.reports.trial-balance', 'laporan_keuangan', 'view'],
            ['Keuangan', 'Buku Besar', 'Ringkasan mutasi seluruh akun dalam rentang tanggal.', 'web.reports.general-ledger', 'laporan_keuangan', 'view'],
            ['Keuangan', 'Arus Kas', 'Kas masuk dan keluar menurut aktivitas (metode langsung).', 'web.reports.cash-flow', 'laporan_keuangan', 'view'],
            ['Keuangan', 'Histori Akun', 'Mutasi satu akun dengan saldo berjalan.', 'web.reports.account-history', 'histori_akun', 'view'],
            ['Keuangan', 'Histori Bank', 'Mutasi satu rekening dari semua modul.', 'web.reports.bank-history', 'histori_bank', 'view'],
            ['Keuangan', 'Log Aktivitas Jurnal', 'Riwayat posting dan pembatalan jurnal.', 'web.reports.journal-log', 'log_aktivitas_jurnal', 'view'],
            ['Penjualan', 'Umur Piutang', 'Piutang pelanggan per rentang jatuh tempo.', 'web.reports.ar-aging', 'umur_piutang', 'view'],
            ['Pembelian', 'Umur Utang', 'Utang ke pemasok per rentang jatuh tempo.', 'web.reports.ap-aging', 'umur_utang', 'view'],
            ['Persediaan', 'Barang per Gudang', 'Saldo barang di setiap gudang.', 'web.reports.stock-per-warehouse', 'barang_per_gudang', 'view'],
            ['Persediaan', 'Kartu Stok', 'Mutasi satu barang di satu gudang dengan saldo berjalan.', 'web.reports.stock-card', 'barang_per_gudang', 'view'],
            ['Persediaan', 'Barang Stok Minimum', 'Barang yang saldonya di bawah minimum.', 'web.stock.min-stock.index', 'barang_stok_minimum', 'view'],
            ['Persediaan', 'Pemenuhan Pesanan', 'Sisa pesanan penjualan dibandingkan dengan stok gudang.', 'web.stock.fulfillment.index', 'pemenuhan_pesanan', 'view'],
            ['Aset Tetap', 'Aset per Lokasi', 'Jumlah, harga perolehan, dan nilai buku aset aktif per lokasi.', 'web.reports.assets-per-location', 'aset_per_lokasi', 'view'],
            ['Pajak', 'SPT PPN / PPnBM', 'Rekap PPN Keluaran dan Masukan per masa pajak.', 'web.reports.vat-return', 'spt_ppn_ppnbm', 'view'],
            ['Pengaturan', 'Log Aktivitas', 'Riwayat perubahan data oleh pengguna.', 'web.reports.activity-log', 'khusus', 'lihat_log'],
        ];
        $groups = [];
        foreach ($all as [$grup, $judul, $ket, $route, $fitur, $aksi]) {
            if ($checker->can($u, $fitur, $aksi)) {
                $groups[$grup][] = ['judul' => $judul, 'ket' => $ket, 'url' => route($route)];
            }
        }

        return view('pages.reports.index', ['groups' => $groups]);
    }

    public function accountHistory(Request $request, AccountHistoryService $svc, LookupOptions $lookup): View
    {
        $f = $request->validate([
            'account_id' => ['sometimes', 'nullable', 'integer'], 'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'], 'cursor' => ['sometimes', 'nullable', 'string', 'max:60'],
            'termasuk_penutup' => ['sometimes', 'boolean'],
        ]);
        $f['dari'] = $f['dari'] ?? now()->startOfMonth()->toDateString();
        $f['sampai'] = $f['sampai'] ?? now()->toDateString();
        $data = null;
        $error = null;
        if (! empty($f['account_id'])) {
            try {
                $data = $svc->history((int) $f['account_id'], $f['dari'], $f['sampai'], $f['cursor'] ?? null, 100, $request->boolean('termasuk_penutup'));
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }

        return view('pages.reports.account-history', ['f' => $f, 'data' => $data, 'error' => $error, 'accounts' => $lookup->postableAccounts(), 'penutup' => $request->boolean('termasuk_penutup')]);
    }

    public function bankHistory(Request $request, BankHistoryService $svc, LookupOptions $lookup): View
    {
        $f = $request->validate([
            'rekening_id' => ['sometimes', 'nullable', 'integer'], 'dari' => ['sometimes', 'nullable', 'date'],
            'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'], 'cursor' => ['sometimes', 'nullable', 'string', 'max:60'],
        ]);
        $f['dari'] = $f['dari'] ?? now()->startOfMonth()->toDateString();
        $f['sampai'] = $f['sampai'] ?? now()->toDateString();
        $data = null;
        $error = null;
        if (! empty($f['rekening_id'])) {
            try {
                $data = $svc->history((int) $f['rekening_id'], $f['dari'], $f['sampai'], $f['cursor'] ?? null, 100);
            } catch (DomainException $e) {
                $error = $e->getMessage();
            }
        }

        return view('pages.reports.bank-history', ['f' => $f, 'data' => $data, 'error' => $error, 'banks' => $lookup->bankAccounts(false)]);
    }

    public function stockPerWarehouse(Request $request, StockReportService $svc, LookupOptions $lookup, PermissionChecker $checker): View
    {
        $f = $request->validate([
            'warehouse_id' => ['sometimes', 'nullable', 'integer'], 'q' => ['sometimes', 'nullable', 'string', 'max:50'],
            'hanya_ada_stok' => ['sometimes', 'boolean'], 'after_item_id' => ['sometimes', 'nullable', 'integer'], 'after_warehouse_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $withCost = $checker->can($request->user(), 'khusus', 'lihat_hpp');
        $data = $svc->perWarehouse(array_filter($f + ['hanya_ada_stok' => $request->boolean('hanya_ada_stok')], fn ($v) => $v !== null && $v !== '' && $v !== false) + ['limit' => 50], $withCost);

        return view('pages.reports.stock-per-warehouse', [
            'f' => $f, 'data' => $data, 'withCost' => $withCost, 'warehouses' => $lookup->warehouses(false), 'onlyStock' => $request->boolean('hanya_ada_stok'),
        ]);
    }

    public function assetsPerLocation(AssetLocationService $svc): View
    {
        return view('pages.reports.assets-per-location', ['data' => $svc->report()]);
    }

    public function vatReturn(Request $request, VatReturnService $svc): View
    {
        $f = $request->validate(['masa' => ['sometimes', 'nullable', 'date_format:Y-m'], 'rinci' => ['sometimes', 'boolean']]);
        $masa = $f['masa'] ?? now()->format('Y-m');

        return view('pages.reports.vat-return', ['masa' => $masa, 'rinci' => $request->boolean('rinci'), 'data' => $svc->build($masa, $request->boolean('rinci'))]);
    }

    public function activityLog(Request $request, ActivityLogService $svc): View
    {
        return $this->log($request, $svc, false);
    }

    public function journalLog(Request $request, ActivityLogService $svc): View
    {
        return $this->log($request, $svc, true);
    }

    private function log(Request $request, ActivityLogService $svc, bool $journal): View
    {
        $f = $request->validate([
            'entity_type' => ['sometimes', 'nullable', 'string', 'max:60'], 'aksi' => ['sometimes', 'nullable', 'string', 'max:40'],
            'dari' => ['sometimes', 'nullable', 'date'], 'sampai' => ['sometimes', 'nullable', 'date', 'after_or_equal:dari'],
            'before_id' => ['sometimes', 'nullable', 'integer'],
        ]);
        $q = array_filter($f, fn ($v) => $v !== null && $v !== '') + ['limit' => 50];
        if ($journal) {
            $q['entity_type'] = 'journal';
        }
        $res = $svc->search($q);

        return view('pages.reports.activity-log', [
            'f' => $f, 'rows' => $res['data'], 'next' => $res['next_before_id'], 'journal' => $journal,
            'title' => $journal ? 'Log Aktivitas Jurnal' : 'Log Aktivitas', 'route' => $journal ? 'web.reports.journal-log' : 'web.reports.activity-log',
        ]);
    }
}
