<?php

namespace App\Services\FixedAssets\Changes;

use App\Models\User;
use App\Services\Accounting\Posting\AbstractPostingHandler;
use App\Services\Accounting\Posting\JournalRule;
use App\Exceptions\PostingException;
use App\Services\Accounting\Posting\PostingResult;
use App\Services\Accounting\Posting\StockMovementResult;
use App\Models\AssetCategory;
use App\Models\AssetChange;
use App\Models\FixedAsset;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Posting Perubahan Aset Tetap lewat orkestrator ALG-02. Renovasi: Dr Aset Tetap // Cr Kas/Bank/Hutang. Koreksi umur/residu: tanpa jurnal
 * (orkestrator hanya menulis nomor + status). Posting mengubah harga/residu/umur aset dan menandai bulan hitung ulang (susut_rebase_bulan).
 * Void memulihkan snapshot, ditolak bila ada perubahan yang lebih baru, penyusutan sejak bulan berlaku, aset sudah dilepas,
 * atau jurnal renovasi sudah direkonsiliasi bank.
 */
class AssetChangePostingHandler extends AbstractPostingHandler
{
    public const DOC = 'asset_change';

    public function journalRules(): array
    {
        return [
            new JournalRule(self::DOC, 'D', 'laba_rugi_pelepasan_aset', '0', each: 'debit'),
            new JournalRule(self::DOC, 'K', 'laba_rugi_pelepasan_aset', '0', each: 'kredit'),
        ];
    }

    public function docType(): string
    {
        return self::DOC;
    }

    public function feature(): string
    {
        return 'perubahan_aset_tetap';
    }

    public function find(int $id, bool $lock = false): Model
    {
        $q = AssetChange::query();
        if ($lock) {
            $q->lockForUpdate();
        }

        return $q->findOrFail($id);
    }

    public function tanggal(Model $doc): string
    {
        return $doc->tanggal->toDateString();
    }

    public function status(Model $doc): string
    {
        return (string) $doc->status;
    }

    public function validate(Model $doc, User $user): void
    {
        $asset = FixedAsset::query()->findOrFail($doc->asset_id);
        if ($asset->status !== 'aktif') {
            throw PostingException::rule("Aset {$asset->kode} sudah dilepas.");
        }
        $this->figures($asset, $doc); // lempar FixedAssetException
    }

    public function ruleContext(Model $doc, ?array $taxes, StockMovementResult $stock): array
    {
        $asset = FixedAsset::query()->lockForUpdate()->findOrFail($doc->asset_id); // urutan kunci: dokumen -> aset
        if ($asset->status !== 'aktif') {
            throw PostingException::rule("Aset {$asset->kode} sudah dilepas.");
        }
        $this->figures($asset, $doc);

        $ctx = ['lists' => app(AssetChangeCalculator::class)->journalLists(
            AssetCategory::query()->findOrFail($asset->category_id), (string) $doc->tambah_harga,
            $doc->akun_sumber_id !== null ? (int) $doc->akun_sumber_id : null, $asset->kode,
        )];
        // Koreksi umur/residu tanpa renovasi: memang tanpa jurnal (orkestrator hanya menulis nomor dan status).
        if (bccomp((string) $doc->tambah_harga, '0', 4) <= 0) {
            $ctx['flags'] = ['ada_jurnal' => false];
        }

        return $ctx;
    }

    public function markPosted(Model $doc, PostingResult $result, User $user): void
    {
        $asset = FixedAsset::query()->lockForUpdate()->findOrFail($doc->asset_id);
        $f = $this->figures($asset, $doc);

        $doc->forceFill([
            'nomor' => $result->nomor, 'status' => 'posted',
            'harga_sebelum' => $f['harga_sebelum'], 'residu_sebelum' => $f['residu_sebelum'], 'umur_sebelum' => $f['umur_sebelum'], 'rebase_sebelum' => $f['rebase_sebelum'],
            'harga_sesudah' => $f['harga_sesudah'], 'residu_sesudah' => $f['residu_sesudah'], 'umur_sesudah' => $f['umur_sesudah'], 'rebase_sesudah' => $f['rebase_sesudah'],
            'akumulasi_saat_ubah' => $f['akumulasi'], 'journal_id' => $result->journalIds[0] ?? null,
            'diposting_oleh' => $user->getKey(), 'diposting_pada' => now(), 'updated_by' => $user->getKey(),
        ])->save();

        $asset->forceFill([
            'harga_perolehan' => $f['harga_sesudah'], 'nilai_residu' => $f['residu_sesudah'], 'umur_bulan' => $f['umur_sesudah'],
            'susut_rebase_bulan' => $f['rebase_sesudah'] ?? $asset->susut_rebase_bulan, 'updated_by' => $user->getKey(),
        ])->save();
    }

    public function blockers(Model $doc): array
    {
        $out = [];

        // perubahan yang lebih baru atas aset yang sama (pemulihan snapshot harus berurutan terbalik)
        foreach (AssetChange::query()->where('asset_id', $doc->asset_id)->where('status', 'posted')->where('id', '>', $doc->getKey())->orderBy('id')->get(['nomor']) as $c) {
            $out[] = ['doc_type' => self::DOC, 'nomor' => (string) $c->nomor];
        }

        // penyusutan sejak bulan berlaku
        $efektif = CarbonImmutable::parse($this->tanggal($doc))->startOfMonth()->addMonth()->toDateString();
        $rows = DB::table('depreciation_schedules as s')
            ->join('accounting_periods as p', fn ($j) => $j->on('p.id', '=', 's.period_id')->on('p.company_id', '=', 's.company_id'))
            ->where('s.company_id', $doc->company_id)->where('s.asset_id', $doc->asset_id)->where('s.jenis', 'komersial')->where('p.tanggal_mulai', '>=', $efektif)
            ->orderBy('p.tanggal_mulai')->get(['p.tanggal_mulai']);
        foreach ($rows as $r) {
            $out[] = ['doc_type' => 'depreciation_run', 'nomor' => substr((string) $r->tanggal_mulai, 0, 7)];
        }

        $asset = FixedAsset::query()->find($doc->asset_id);
        if ($asset && $asset->status === 'dilepas') {
            $out[] = ['doc_type' => 'asset_disposal', 'nomor' => (string) $asset->kode];
        }

        return $out;
    }

    public function isReconciled(Model $doc): bool
    {
        return DB::table('reconciliation_items as ri')
            ->join('journal_lines as jl', fn ($j) => $j->on('jl.id', '=', 'ri.journal_line_id')->on('jl.company_id', '=', 'ri.company_id'))
            ->join('journals as j', fn ($j) => $j->on('j.id', '=', 'jl.journal_id')->on('j.company_id', '=', 'jl.company_id'))
            ->where('ri.company_id', $doc->company_id)->where('j.source_type', self::DOC)->where('j.source_id', $doc->getKey())
            ->exists();
    }

    public function restoreSources(Model $doc): void
    {
        FixedAsset::query()->where('id', $doc->asset_id)->update([
            'harga_perolehan' => $doc->harga_sebelum, 'nilai_residu' => $doc->residu_sebelum, 'umur_bulan' => $doc->umur_sebelum, 'susut_rebase_bulan' => $doc->rebase_sebelum,
        ]);
    }

    public function markVoid(Model $doc, string $reason, User $user): void
    {
        $doc->forceFill(['status' => 'void', 'void_oleh' => $user->getKey(), 'void_pada' => now(), 'alasan_void' => $reason, 'updated_by' => $user->getKey()])->save();
    }

    public function eventPayload(Model $doc): array
    {
        return ['asset_id' => (int) $doc->asset_id, 'tambah_harga' => (string) $doc->tambah_harga];
    }

    public function journalMemo(Model $doc): ?string
    {
        return $doc->memo ?: "Perubahan aset: {$doc->alasan}";
    }

    private function figures(FixedAsset $asset, Model $doc): array
    {
        return app(AssetChangeCalculator::class)->figures(
            $asset, $this->tanggal($doc), (string) $doc->tambah_harga,
            $doc->umur_baru !== null ? (int) $doc->umur_baru : null, $doc->residu_baru !== null ? (string) $doc->residu_baru : null,
        );
    }
}
