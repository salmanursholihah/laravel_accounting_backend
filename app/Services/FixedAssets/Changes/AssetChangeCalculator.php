<?php

namespace App\Services\FixedAssets\Changes;

use App\Services\Accounting\Support\Money;
use App\Exceptions\FixedAssetException;
use App\Models\AssetCategory;
use App\Models\FixedAsset;
use App\Services\Platform\Tenancy\CurrentCompany;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Angka Perubahan Aset. Perubahan berlaku mulai BULAN BERIKUTNYA setelah bulan tanggal dokumen (bulan ke-n0 = n + 1, n = bulan ke-n
 * dari bulan tanggal dokumen). Syarat: penyusutan sampai bulan dokumen sudah lengkap, dan belum ada penyusutan sesudah bulan dokumen
 * (kalau ada: batalkan dulu lewat Pembatalan Penyusutan). Aset yang sudah habis disusutkan (n >= umur) ditolak.
 * Bulan yang sudah disusutkan tidak diubah; mulai bulan n0 garis lurus = (harga baru - residu baru - akumulasi) / sisa bulan.
 */
class AssetChangeCalculator
{
    public function __construct(private CurrentCompany $current)
    {
    }

    /**
     * @return array{harga_sebelum:string,residu_sebelum:string,umur_sebelum:int,rebase_sebelum:?int,harga_sesudah:string,residu_sesudah:string,umur_sesudah:int,
     *               rebase_sesudah:?int,akumulasi:string,bulan_dokumen_ke:int,tambah_harga:string,estimasi_bulanan:?string}
     */
    public function figures(FixedAsset $a, string $tanggal, string $tambah, ?int $umurBaru, ?string $residuBaru): array
    {
        if ($tanggal < $a->tanggal_perolehan->toDateString()) {
            throw new FixedAssetException('Tanggal perubahan tidak boleh sebelum tanggal perolehan aset.', 'change_before_acquisition');
        }

        $awal = CarbonImmutable::parse($tanggal)->startOfMonth();
        $mulai = $a->tanggal_mulai_susut;
        $n = ($awal->year - $mulai->year) * 12 + ($awal->month - $mulai->month) + 1;
        $umurLama = (int) $a->umur_bulan;
        $bulanAwalLama = (int) ($a->bulan_susut_awal ?? 0); // aset lama: bulan yang sudah disusutkan sebelum pembukuan
        if ($bulanAwalLama > 0 && $n <= $bulanAwalLama) {
            throw new FixedAssetException('Tanggal perubahan jatuh sebelum bulan pertama pembukuan. Aset lama baru bisa diubah mulai bulan pertama pembukuan.', 'change_before_books_start');
        }
        if ($n >= $umurLama) {
            throw new FixedAssetException('Aset sudah habis disusutkan pada bulan perubahan. Perubahan Aset tidak bisa dilakukan.', 'asset_fully_depreciated', 409);
        }

        $rows = DB::table('depreciation_schedules as s')
            ->join('accounting_periods as p', fn ($j) => $j->on('p.id', '=', 's.period_id')->on('p.company_id', '=', 's.company_id'))
            ->where('s.company_id', $this->current->id())->where('s.asset_id', $a->getKey())->where('s.jenis', 'komersial')
            ->get(['p.tanggal_mulai', 's.akumulasi']);

        $batas = $awal->toDateString();
        $sampai = $rows->filter(fn ($r) => (string) $r->tanggal_mulai <= $batas);
        $sesudah = $rows->count() - $sampai->count();
        if ($sesudah > 0) {
            throw new FixedAssetException('Aset sudah disusutkan sesudah bulan perubahan. Batalkan penyusutan periode terakhir dulu (Pembatalan Penyusutan) atau pakai tanggal yang lebih akhir.', 'depreciation_after_change', 409);
        }
        $wajib = max(0, $n);
        // Bulan pertama aset baru yang belum pernah disusutkan: tidak ada yang perlu dilengkapi; bulan itu menyusut dengan rumus lama.
        $bulanPertama = $n === 1 && $bulanAwalLama === 0 && $sampai->count() === 0;
        if (! $bulanPertama && $sampai->count() + $bulanAwalLama !== $wajib) {
            $perlu = $wajib - $bulanAwalLama;
            throw new FixedAssetException("Penyusutan sampai bulan perubahan belum lengkap ({$sampai->count()} dari {$perlu} bulan). Jalankan Penyusutan periode sebelumnya dulu.", 'depreciation_not_run', 409);
        }

        $akum = $a->akumulasi_awal !== null ? Money::round((string) $a->akumulasi_awal) : '0.0000';
        foreach ($sampai as $r) {
            if (Money::cmp((string) $r->akumulasi, $akum) > 0) {
                $akum = Money::round((string) $r->akumulasi);
            }
        }

        $tambah = Money::round($tambah);
        $hargaLama = Money::round((string) $a->harga_perolehan);
        $residuLama = Money::round((string) $a->nilai_residu);
        $hargaBaru = Money::add($hargaLama, $tambah);
        $umur = $umurBaru ?? $umurLama;
        $residu = $residuBaru !== null ? Money::round($residuBaru) : $residuLama;

        if (Money::cmp($tambah, '0') === 0 && $umur === $umurLama && Money::cmp($residu, $residuLama) === 0) {
            throw new FixedAssetException('Tidak ada yang berubah: isi tambahan harga, umur baru, atau residu baru yang berbeda.', 'no_change');
        }
        if ($umur < 1 || $umur > 600) {
            throw new FixedAssetException('Umur manfaat harus 1 sampai 600 bulan.', 'validation');
        }
        if (Money::cmp($residu, $hargaBaru) >= 0) {
            throw new FixedAssetException('Nilai residu harus lebih kecil dari harga perolehan baru.', 'validation');
        }
        $dasar = Money::sub($hargaBaru, $residu);
        if (Money::cmp($akum, $dasar) > 0) {
            throw new FixedAssetException("Akumulasi penyusutan ({$akum}) sudah melebihi dasar penyusutan baru ({$dasar}). Turunkan residu atau tambah harga.", 'accumulated_exceeds_base');
        }

        $n0 = $n >= 1 ? $n + 1 : null; // bulan ke-n pertama yang memakai dasar baru; null = aset belum mulai disusutkan
        $minUmur = $n0 ?? 1;
        if ($umur < $minUmur) {
            throw new FixedAssetException("Umur baru terlalu pendek: minimal {$minUmur} bulan (sudah disusutkan {$n} bulan).", 'life_too_short');
        }

        $sisa = $umur - (($n0 ?? 1) - 1);
        $estimasi = $a->metode === 'saldo_menurun' ? null : bcdiv(Money::sub($dasar, $akum), (string) $sisa, 4);

        return [
            'harga_sebelum' => $hargaLama, 'residu_sebelum' => $residuLama, 'umur_sebelum' => $umurLama, 'rebase_sebelum' => $a->susut_rebase_bulan !== null ? (int) $a->susut_rebase_bulan : null,
            'harga_sesudah' => $hargaBaru, 'residu_sesudah' => $residu, 'umur_sesudah' => $umur, 'rebase_sesudah' => $n0,
            'akumulasi' => $akum, 'bulan_dokumen_ke' => $n, 'tambah_harga' => $tambah, 'estimasi_bulanan' => $estimasi,
        ];
    }

    /** Dr Aset Tetap // Cr Kas/Bank/Hutang; kosong bila tanpa renovasi (tanpa jurnal). */
    public function journalLists(AssetCategory $cat, string $tambah, ?int $akunSumberId, string $label): array
    {
        if (Money::cmp($tambah, '0') <= 0) {
            return ['debit' => [], 'kredit' => []];
        }

        return [
            'debit' => [['amount' => Money::round($tambah), 'account_id' => (int) $cat->akun_aset_id, 'memo' => "Renovasi {$label}"]],
            'kredit' => [['amount' => Money::round($tambah), 'account_id' => $akunSumberId, 'memo' => "Pembayaran renovasi {$label}"]],
        ];
    }
}
