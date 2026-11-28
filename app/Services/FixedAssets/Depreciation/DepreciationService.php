<?php

namespace App\Services\FixedAssets\Depreciation;

use App\Models\User;
use App\Services\Accounting\Ledger\JournalDraft;
use App\Services\Accounting\Ledger\JournalService;
use App\Models\AccountingPeriod;
use App\Services\Accounting\Support\Money;
use App\Exceptions\FixedAssetException;
use App\Models\AssetCategory;
use App\Models\FixedAsset;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Penyusutan aset tetap garis lurus (ALG-08), idempoten per (aset, periode).
 *
 * Bulan ke-n aset = selisih bulan sejak tanggal_mulai_susut + 1. Penyusutan bulanan = (harga - residu) / umur dipotong ke 4 desimal;
 * bulan terakhir (n = umur) = sisa agar nilai buku = residu. Jadwal harus berurutan: bulan n hanya bisa diproses bila n-1 bulan
 * sebelumnya sudah ada (kalau tidak: previous_period_not_run). Satu jurnal per kategori per periode, tanggal = akhir periode:
 * Dr akun beban penyusutan, Cr akun akumulasi penyusutan (akun dari Kategori Aset). Seluruh periode diproses dalam satu transaksi.
 * Aset lama (bulan_susut_awal > 0): bulan ke-n tetap dihitung sejak tanggal_mulai_susut; akumulasi awal dibawa dari akumulasi_awal.
 * Sesudah Perubahan Aset / pada aset lama (susut_rebase_bulan <= n): bulan = (dasar - akumulasi) / (umur - n + 1), n = umur menutup sisa.
 * Saldo menurun: nilai = nilai buku awal bulan x tarif_tahunan / 12 (dipotong 4 desimal); bulan terakhir menutup ke residu.
 * void(): membatalkan penyusutan satu periode (jurnal dibalik, jadwal dan run dihapus). Belum ada penyusutan fiskal.
 */
class DepreciationService
{
    public function __construct(private CurrentCompany $current, private JournalService $journals, private AuditLogger $audit)
    {
    }

    /** Pratinjau tanpa menulis apa pun. */
    public function preview(int $periodId): array
    {
        $period = AccountingPeriod::query()->findOrFail($periodId);

        return $this->summarize($period, $this->plan($period, false));
    }

    public function run(int $periodId, User $user): array
    {
        return DB::transaction(function () use ($periodId, $user) {
            $cid = $this->current->id();
            $period = AccountingPeriod::query()->lockForUpdate()->findOrFail($periodId);
            if ($period->status === 'closed') {
                throw new FixedAssetException('Periode sudah Closed. Penyusutan tidak bisa dijalankan.', 'period_closed', 409);
            }

            $plan = $this->plan($period, true);
            $now = now();
            $akhir = $period->tanggal_selesai->toDateString();
            $label = $period->tanggal_mulai->format('m/Y');
            $jurnal = [];

            foreach ($plan as $categoryId => $rows) {
                $cat = AssetCategory::query()->findOrFail($categoryId);
                $total = Money::round(Money::sum(array_column($rows, 'nilai')));

                $runId = (int) DB::table('depreciation_runs')->insertGetId([
                    'company_id' => $cid, 'period_id' => $period->getKey(), 'category_id' => $categoryId, 'journal_id' => null,
                    'jumlah_aset' => count($rows), 'total' => $total,
                    'created_by' => $user->getKey(), 'created_at' => $now, 'updated_by' => $user->getKey(), 'updated_at' => $now,
                ]);

                $journalId = null;
                if (Money::cmp($total, '0') > 0) {
                    $j = $this->journals->post(new JournalDraft(
                        tanggal: $akhir, tipe: 'auto',
                        lines: [
                            ['account_id' => $cat->akun_beban_id, 'debit' => $total, 'kredit' => '0', 'memo' => "Penyusutan {$cat->nama} {$label}"],
                            ['account_id' => $cat->akun_akumulasi_id, 'debit' => '0', 'kredit' => $total, 'memo' => "Akumulasi penyusutan {$cat->nama} {$label}"],
                        ],
                        memo: "Penyusutan aset {$cat->nama} periode {$label}", sourceType: 'depreciation_run', sourceId: $runId, userId: (int) $user->getKey(),
                    ));
                    $journalId = (int) $j->getKey();
                    DB::table('depreciation_runs')->where('company_id', $cid)->where('id', $runId)->update(['journal_id' => $journalId]);
                    $jurnal[] = ['category_id' => $categoryId, 'journal_id' => $journalId, 'nomor' => $j->nomor, 'total' => $total];
                }

                DB::table('depreciation_schedules')->insert(array_map(fn (array $r) => [
                    'company_id' => $cid, 'asset_id' => $r['asset_id'], 'jenis' => 'komersial', 'period_id' => $period->getKey(), 'run_id' => $runId,
                    'bulan_ke' => $r['bulan_ke'], 'nilai_penyusutan' => $r['nilai'], 'akumulasi' => $r['akumulasi'], 'nilai_buku' => $r['nilai_buku'],
                    'journal_id' => $journalId, 'created_by' => $user->getKey(), 'created_at' => $now,
                ], $rows));
            }

            $summary = $this->summarize($period, $plan) + ['jurnal' => $jurnal];
            $this->audit->log('depreciation', (int) $period->getKey(), 'run', null, ['periode' => $label, 'jumlah_aset' => $summary['jumlah_aset'], 'total' => $summary['total']]);

            return $summary;
        });
    }

    /**
     * Batalkan penyusutan satu periode: jurnal tiap run dibalik (JournalService::reverse), baris jadwal dan run dihapus supaya periode bisa
     * dijalankan ulang. Hanya periode terakhir yang sudah disusutkan (tidak boleh ada jadwal periode sesudahnya), periode belum Closed,
     * dan tidak ada disposisi terposting sesudah akhir periode untuk aset yang ikut.
     */
    public function void(int $periodId, string $reason, User $user): array
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new FixedAssetException('Alasan pembatalan wajib diisi.', 'reason_required');
        }

        return DB::transaction(function () use ($periodId, $reason, $user) {
            $cid = $this->current->id();
            $period = AccountingPeriod::query()->lockForUpdate()->findOrFail($periodId);
            if ($period->status === 'closed') {
                throw new FixedAssetException('Periode sudah Closed. Penyusutan tidak bisa dibatalkan.', 'period_closed', 409);
            }

            $runs = DB::table('depreciation_runs')->where('company_id', $cid)->where('period_id', $period->getKey())->lockForUpdate()->orderBy('id')->get();
            if ($runs->isEmpty()) {
                throw new FixedAssetException('Periode ini belum disusutkan.', 'nothing_to_void', 409);
            }

            $start = $period->tanggal_mulai->toDateString();
            $akhir = $period->tanggal_selesai->toDateString();
            $later = DB::table('depreciation_schedules as s')
                ->join('accounting_periods as p', fn ($j) => $j->on('p.id', '=', 's.period_id')->on('p.company_id', '=', 's.company_id'))
                ->where('s.company_id', $cid)->where('s.jenis', 'komersial')->where('p.tanggal_mulai', '>', $start)->exists();
            if ($later) {
                throw new FixedAssetException('Ada penyusutan periode sesudahnya. Batalkan periode terakhir dulu.', 'later_period_exists', 409);
            }

            $assetIds = DB::table('depreciation_schedules')->where('company_id', $cid)->where('period_id', $period->getKey())->pluck('asset_id')->all();
            if ($assetIds !== [] && DB::table('asset_disposals')->where('company_id', $cid)->where('status', 'posted')->whereIn('asset_id', $assetIds)->where('tanggal', '>', $akhir)->exists()) {
                throw new FixedAssetException('Ada disposisi aset terposting sesudah periode ini yang bergantung pada penyusutannya. Void disposisinya dulu.', 'has_disposal', 409);
            }

            $dibalik = [];
            foreach ($runs as $run) {
                if ($run->journal_id !== null) {
                    $rev = $this->journals->reverse((int) $run->journal_id, $reason, (int) $user->getKey());
                    $dibalik[] = ['journal_id' => (int) $run->journal_id, 'pembalik_id' => (int) $rev->getKey()];
                }
            }
            DB::table('depreciation_schedules')->where('company_id', $cid)->where('period_id', $period->getKey())->delete();
            DB::table('depreciation_runs')->where('company_id', $cid)->where('period_id', $period->getKey())->delete();

            $label = $period->tanggal_mulai->format('m/Y');
            $this->audit->log('depreciation', (int) $period->getKey(), 'void', ['periode' => $label, 'jumlah_run' => $runs->count()], ['alasan' => $reason], $reason);

            return ['period_id' => (int) $period->getKey(), 'periode' => $period->tanggal_mulai->format('Y-m'), 'jurnal_dibalik' => $dibalik];
        });
    }

    /**
     * Hitung rencana penyusutan periode, dikelompokkan per kategori: [category_id => list<baris>].
     * Aset yang sudah punya jadwal periode ini dilewati (idempoten). Aset dengan bulan sebelumnya belum diproses menggagalkan seluruhnya.
     */
    private function plan(AccountingPeriod $period, bool $lock): array
    {
        $cid = $this->current->id();
        $start = $period->tanggal_mulai->toDateString();

        $assets = FixedAsset::query()->where('status', 'aktif')->where('tanggal_mulai_susut', '<=', $start)->orderBy('id');
        if ($lock) {
            $assets->lockForUpdate();
        }
        $assets = $assets->get();
        if ($assets->isEmpty()) {
            return [];
        }
        $ids = $assets->pluck('id')->all();

        $sudah = DB::table('depreciation_schedules')->where('company_id', $cid)->where('jenis', 'komersial')->where('period_id', $period->getKey())->whereIn('asset_id', $ids)->pluck('asset_id')->flip();
        $prev = DB::table('depreciation_schedules as s')
            ->join('accounting_periods as p', fn ($j) => $j->on('p.id', '=', 's.period_id')->on('p.company_id', '=', 's.company_id'))
            ->where('s.company_id', $cid)->where('s.jenis', 'komersial')->whereIn('s.asset_id', $ids)->where('p.tanggal_mulai', '<', $start)
            ->groupBy('s.asset_id')->selectRaw('s.asset_id AS asset_id, COUNT(*) AS c, MAX(s.akumulasi) AS m')->get()->keyBy('asset_id');

        $plan = [];
        $tertunda = [];
        foreach ($assets as $a) {
            $n = $this->monthNumber($a->tanggal_mulai_susut->toDateString(), $start);
            $umur = (int) $a->umur_bulan;
            if ($n > $umur || isset($sudah[$a->id])) {
                continue; // habis disusutkan (termasuk aset lama yang sudah habis sebelum pembukuan) atau sudah diproses
            }
            $p = $prev->get($a->id);
            $awalLama = (int) ($a->bulan_susut_awal ?? 0); // bulan yang sudah lewat sebelum pembukuan: tidak punya baris jadwal
            if ((int) ($p->c ?? 0) !== $n - 1 - $awalLama) {
                $tertunda[] = $a->kode;
                continue;
            }

            $dasar = Money::sub((string) $a->harga_perolehan, (string) $a->nilai_residu);
            $akumLalu = $p ? bcadd((string) $p->m, '0', 4) : ($a->akumulasi_awal !== null ? bcadd((string) $a->akumulasi_awal, '0', 4) : '0.0000');
            $rebase = $a->susut_rebase_bulan !== null ? (int) $a->susut_rebase_bulan : null;

            if ($n === $umur) {
                $nilai = Money::sub($dasar, $akumLalu); // bulan terakhir menutup sisa sampai residu
            } elseif ($a->metode === 'saldo_menurun') {
                $buku = Money::sub((string) $a->harga_perolehan, $akumLalu);
                $nilai = bcdiv(bcmul($buku, (string) $a->tarif_tahunan, 10), '1200', 4);
            } elseif ($rebase !== null && $n >= $rebase) {
                $nilai = bcdiv(Money::sub($dasar, $akumLalu), (string) ($umur - $n + 1), 4);
            } else {
                $nilai = bcdiv($dasar, (string) $umur, 4);
            }
            if (Money::cmp(Money::add($akumLalu, $nilai), $dasar) > 0) {
                $nilai = Money::sub($dasar, $akumLalu); // jangan lewat residu
            }
            if (Money::cmp($nilai, '0') < 0) {
                $nilai = '0.0000';
            }
            $akum = Money::add($akumLalu, $nilai);

            $plan[(int) $a->category_id][] = [
                'asset_id' => (int) $a->id, 'kode' => $a->kode, 'nama' => $a->nama, 'bulan_ke' => $n,
                'nilai' => $nilai, 'akumulasi' => $akum, 'nilai_buku' => Money::sub((string) $a->harga_perolehan, $akum),
            ];
        }

        if ($tertunda !== []) {
            $daftar = implode(', ', array_slice($tertunda, 0, 10)) . (count($tertunda) > 10 ? ', ...' : '');
            throw new FixedAssetException("Ada aset yang belum disusutkan di periode sebelumnya: {$daftar}. Jalankan penyusutan periode sebelumnya dulu.", 'previous_period_not_run', 409);
        }
        ksort($plan);

        return $plan;
    }

    private function summarize(AccountingPeriod $period, array $plan): array
    {
        $rows = [];
        foreach ($plan as $categoryId => $list) {
            foreach ($list as $r) {
                $rows[] = $r + ['category_id' => $categoryId];
            }
        }

        return [
            'period_id' => (int) $period->getKey(), 'periode' => $period->tanggal_mulai->format('Y-m'),
            'jumlah_aset' => count($rows), 'total' => Money::sum(array_column($rows, 'nilai')), 'rincian' => $rows,
        ];
    }

    /** Bulan ke-n (1-based) dari dua tanggal awal bulan. */
    private function monthNumber(string $mulaiSusut, string $periodeMulai): int
    {
        $a = CarbonImmutable::parse($mulaiSusut);
        $b = CarbonImmutable::parse($periodeMulai);

        return ($b->year - $a->year) * 12 + ($b->month - $a->month) + 1;
    }
}
