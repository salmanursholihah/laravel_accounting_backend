<?php

namespace App\Modules\Accounting\Reports;

use App\Modules\Accounting\ChartOfAccounts\SystemAccountMissing;
use App\Modules\Accounting\ChartOfAccounts\SystemAccountService;
use App\Modules\Accounting\Support\Money;
use App\Modules\Platform\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bantuan SPT Masa PPN / PPnBM (UC-59): dibaca dari jurnal akun PPN per masa pajak (bulan). Jurnal pembalik (void) ikut menetralkan.
 * Ini rekap pendukung, BUKAN bentuk SPT final dan bukan e-Faktur; konfirmasikan angka dan aturan ke konsultan pajak.
 */
class VatReturnService
{
    public function __construct(private CurrentCompany $current, private SystemAccountService $accounts)
    {
    }

    public function build(string $masa, bool $rinci = false): array
    {
        $cid = $this->current->id();
        $start = CarbonImmutable::createFromFormat('!Y-m', $masa)->startOfMonth();
        $dari = $start->toDateString();
        $sampai = $start->endOfMonth()->toDateString();
        $peringatan = [];

        $net = fn (string $key, string $arah) => $this->net($cid, $key, $arah, $dari, $sampai, $peringatan);
        $keluaran = $net('ppn_keluaran', 'K');
        $masukan = $net('ppn_masukan', 'D');
        $ppnbm = $net('utang_ppnbm', 'K');

        $dppJual = $this->sumDpp('sales_invoices', $cid, $dari, $sampai);
        $dppBeli = $this->sumDpp('purchase_invoices', $cid, $dari, $sampai);

        $selisih = Money::sub($keluaran['jumlah'], $masukan['jumlah']);
        $out = [
            'masa' => $masa, 'periode' => ['dari' => $dari, 'sampai' => $sampai],
            'penjualan' => ['dpp' => $dppJual, 'ppn_keluaran' => $keluaran['jumlah']],
            'pembelian' => ['dpp' => $dppBeli, 'ppn_masukan' => $masukan['jumlah']],
            'ppnbm_penjualan' => $ppnbm['jumlah'],
            'ppn_kurang_lebih_bayar' => Money::round($selisih),
            'keterangan_hasil' => Money::cmp($selisih, '0') >= 0 ? 'Kurang bayar' : 'Lebih bayar',
            'peringatan' => $peringatan,
            'catatan' => 'Rekap dari jurnal. PPN Masukan yang tidak dikreditkan masuk biaya perolehan dan tidak tampil di sini.',
        ];
        if ($rinci) {
            $out['rincian'] = ['ppn_keluaran' => $keluaran['baris'], 'ppn_masukan' => $masukan['baris']];
        }

        return $out;
    }

    private function net(int $cid, string $key, string $normal, string $dari, string $sampai, array &$warn): array
    {
        try {
            $acc = $this->accounts->resolve($key);
        } catch (SystemAccountMissing) {
            $warn[] = "Akun sistem '{$key}' belum dipetakan di Preferensi; nilainya dianggap 0.";

            return ['jumlah' => '0.0000', 'baris' => []];
        }
        $rows = DB::select(
            'SELECT j.id, j.nomor, j.tanggal, j.source_type, j.source_id, SUM(jl.debit) AS d, SUM(jl.kredit) AS k
             FROM journal_lines jl JOIN journals j ON j.id = jl.journal_id AND j.company_id = jl.company_id
             WHERE jl.company_id = ? AND jl.account_id = ? AND j.tanggal BETWEEN ? AND ? AND j.is_opening = 0 AND j.is_closing = 0
             GROUP BY j.id, j.nomor, j.tanggal, j.source_type, j.source_id ORDER BY j.tanggal, j.id LIMIT 2000',
            [$cid, $acc->getKey(), $dari, $sampai]
        );
        $total = '0';
        $baris = [];
        foreach ($rows as $r) {
            $n = $normal === 'K' ? Money::sub((string) $r->k, (string) $r->d) : Money::sub((string) $r->d, (string) $r->k);
            $total = Money::add($total, $n);
            $baris[] = ['journal_id' => (int) $r->id, 'nomor' => $r->nomor, 'tanggal' => $r->tanggal, 'source_type' => $r->source_type, 'source_id' => $r->source_id, 'jumlah' => Money::round($n)];
        }
        if (count($rows) === 2000) {
            $warn[] = "Rincian akun '{$key}' dipotong 2000 jurnal; total bisa tidak lengkap. Persempit masa atau pakai Histori Akun.";
        }

        return ['jumlah' => Money::round($total), 'baris' => $baris];
    }

    private function sumDpp(string $table, int $cid, string $dari, string $sampai): string
    {
        if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'dpp')) {
            return '0.0000';
        }
        $v = DB::table($table)->where('company_id', $cid)->where('status', 'posted')->whereBetween('tanggal', [$dari, $sampai])->pluck('dpp');

        return Money::round(Money::sum($v->map(fn ($x) => (string) $x)));
    }
}
