<?php

namespace App\Modules\FixedAssets\Changes;

use App\Models\User;
use App\Modules\Accounting\ChartOfAccounts\Account;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Accounting\Support\Money;
use App\Modules\FixedAssets\FixedAssetException;
use App\Modules\FixedAssets\Models\AssetCategory;
use App\Modules\FixedAssets\Models\AssetChange;
use App\Modules\FixedAssets\Models\FixedAsset;
use App\Modules\Platform\Audit\AuditLogger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draf Perubahan Aset Tetap (UC-56). Hanya Draft yang boleh diubah/dihapus. Angka final, nomor, jurnal, dan perubahan pada aset
 * terjadi saat Posting lewat orkestrator + AssetChangePostingHandler; di sini hanya validasi draf dan pratinjau.
 */
class AssetChangeService
{
    public const DOC = 'asset_change';

    public function __construct(
        private AuditLogger $audit,
        private PeriodService $periods,
        private AssetChangeCalculator $calc,
    ) {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'asset_id' => ['required', 'integer'],
            'tambah_harga' => ['sometimes', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'umur_baru' => ['nullable', 'integer', 'between:1,600'],
            'residu_baru' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'akun_sumber_id' => ['nullable', 'integer'],
            'alasan' => ['required', 'string', 'max:500'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
        ];
    }

    public function find(int $id): AssetChange
    {
        return AssetChange::query()->findOrFail($id);
    }

    public function list(array $f = []): array
    {
        $limit = min(100, max(1, (int) ($f['limit'] ?? 50)));
        $q = AssetChange::query()->orderByDesc('id');
        foreach (['status', 'asset_id'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if (! empty($f['before_id'])) {
            $q->where('id', '<', (int) $f['before_id']);
        }
        $rows = $q->limit($limit + 1)->get();
        $more = $rows->count() > $limit;
        $rows = $rows->take($limit)->values();

        return ['data' => $rows, 'next_before_id' => $more ? (int) $rows->last()->id : null];
    }

    /** Pratinjau angka sebelum/sesudah dan jurnal TANPA menyimpan apa pun. */
    public function preview(int $assetId, string $tanggal, string $tambah, ?int $umurBaru, ?string $residuBaru, ?int $akunSumberId): array
    {
        $asset = FixedAsset::query()->findOrFail($assetId);
        if ($asset->status !== 'aktif') {
            throw new FixedAssetException('Aset sudah dilepas.', 'asset_disposed', 409);
        }
        $tanggal = Carbon::parse($tanggal)->toDateString();
        $tambah = Money::round($tambah);
        if (Money::cmp($tambah, '0') > 0) {
            $this->assertSourceAccount($akunSumberId);
        }

        $f = $this->calc->figures($asset, $tanggal, $tambah, $umurBaru, $residuBaru);
        $lists = $this->calc->journalLists(AssetCategory::query()->findOrFail($asset->category_id), $tambah, $akunSumberId, $asset->kode);

        $baris = [];
        foreach (['debit' => 'D', 'kredit' => 'K'] as $list => $sisi) {
            foreach ($lists[$list] as $b) {
                $akun = Account::query()->find($b['account_id']);
                $baris[] = ['sisi' => $sisi, 'account_id' => $akun?->getKey(), 'kode' => $akun?->kode, 'nama' => $akun?->nama, 'jumlah' => $b['amount']];
            }
        }

        return ['asset_id' => (int) $asset->getKey(), 'tanggal' => $tanggal, 'mulai_berlaku' => Carbon::parse($tanggal)->startOfMonth()->addMonth()->toDateString()] + $f + ['jurnal' => $baris];
    }

    public function create(array $data, User $user): AssetChange
    {
        $header = $this->prepare($data, null);

        return DB::transaction(function () use ($header, $user) {
            $c = AssetChange::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->audit->log(self::DOC, (int) $c->getKey(), 'create', null, $header, null, null, (int) $user->getKey());

            return $c;
        });
    }

    public function update(int $id, array $data, User $user): AssetChange
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $c = AssetChange::query()->lockForUpdate()->findOrFail($id);
            $this->assertDraft($c);
            if (isset($data['version']) && (int) $data['version'] !== (int) $c->version) {
                throw new FixedAssetException('Dokumen sudah diubah orang lain. Muat ulang lalu ulangi perubahan Anda.', 'edit_conflict', 409);
            }

            $before = $c->only(['tanggal', 'asset_id', 'tambah_harga', 'umur_baru', 'residu_baru', 'akun_sumber_id', 'alasan', 'memo']);
            $header = $this->prepare($data, $c);
            $c->forceFill($header + ['version' => (int) $c->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, $id, 'update', $before, $header, null, null, (int) $user->getKey());

            return $c;
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $c = AssetChange::query()->lockForUpdate()->findOrFail($id);
            $this->assertDraft($c);
            $this->audit->log(self::DOC, $id, 'delete', $c->only(['asset_id', 'tanggal', 'tambah_harga']), null, null, null, (int) $user->getKey());
            $c->delete();
        });
    }

    public function present(AssetChange $c): array
    {
        $a = FixedAsset::query()->find($c->asset_id);
        $dec = fn ($v) => $v !== null ? (string) $v : null;

        return [
            'id' => (int) $c->id, 'nomor' => $c->nomor, 'status' => $c->status, 'tanggal' => $c->tanggal->toDateString(),
            'asset' => ['id' => (int) $c->asset_id, 'kode' => $a?->kode, 'nama' => $a?->nama],
            'tambah_harga' => Money::round((string) $c->tambah_harga), 'umur_baru' => $c->umur_baru !== null ? (int) $c->umur_baru : null,
            'residu_baru' => $dec($c->residu_baru), 'akun_sumber_id' => $c->akun_sumber_id, 'alasan' => $c->alasan, 'memo' => $c->memo,
            'sebelum' => ['harga' => $dec($c->harga_sebelum), 'residu' => $dec($c->residu_sebelum), 'umur' => $c->umur_sebelum],
            'sesudah' => ['harga' => $dec($c->harga_sesudah), 'residu' => $dec($c->residu_sesudah), 'umur' => $c->umur_sesudah, 'bulan_ke_mulai' => $c->rebase_sesudah],
            'akumulasi_saat_ubah' => $dec($c->akumulasi_saat_ubah), 'journal_id' => $c->journal_id, 'version' => (int) $c->version,
            'diposting_pada' => $c->diposting_pada?->toIso8601String(), 'void_pada' => $c->void_pada?->toIso8601String(), 'alasan_void' => $c->alasan_void,
        ];
    }

    // ------------------------------------------------------------------------------------------ internal

    private function assertDraft(AssetChange $c): void
    {
        if ($c->status !== 'draft') {
            throw new FixedAssetException("Perubahan aset berstatus '{$c->status}' tidak bisa diubah atau dihapus. Gunakan Void untuk membatalkan yang sudah diposting.", 'not_draft');
        }
    }

    private function assertSourceAccount(?int $akunId): void
    {
        $akun = $akunId ? Account::query()->find($akunId) : null;
        if (! $akun || ! in_array($akun->tipe, ['asset', 'liability'], true) || ! $akun->isPostable()) {
            throw new FixedAssetException('Akun sumber wajib berupa akun aset (kas/bank) atau kewajiban (hutang) yang aktif dan bukan akun induk bila ada tambahan harga.', 'account_invalid');
        }
    }

    private function prepare(array $data, ?AssetChange $existing): array
    {
        $tanggal = Carbon::parse($data['tanggal'] ?? $existing?->tanggal)->toDateString();
        $this->periods->assertPostable($tanggal);

        $asset = FixedAsset::query()->find((int) ($data['asset_id'] ?? $existing?->asset_id ?? 0))
            ?? throw new FixedAssetException('Aset tidak ditemukan.', 'asset_not_found', 404);
        if ($asset->status !== 'aktif') {
            throw new FixedAssetException("Aset {$asset->kode} sudah dilepas.", 'asset_disposed', 409);
        }
        if ($tanggal < $asset->tanggal_perolehan->toDateString()) {
            throw new FixedAssetException('Tanggal perubahan tidak boleh sebelum tanggal perolehan aset.', 'change_before_acquisition');
        }

        $tambah = Money::round((string) ($data['tambah_harga'] ?? $existing?->tambah_harga ?? '0'));
        if (Money::cmp($tambah, '0') < 0) {
            throw new FixedAssetException('Tambahan harga tidak boleh negatif.', 'amount_invalid');
        }

        $umur = array_key_exists('umur_baru', $data) ? $data['umur_baru'] : $existing?->umur_baru;
        $umur = $umur !== null ? (int) $umur : null;
        if ($umur !== null && ($umur < 1 || $umur > 600)) {
            throw new FixedAssetException('Umur manfaat harus 1 sampai 600 bulan.', 'validation');
        }
        $residu = array_key_exists('residu_baru', $data) ? $data['residu_baru'] : $existing?->residu_baru;
        $residu = $residu !== null ? Money::round((string) $residu) : null;

        if (Money::cmp($tambah, '0') === 0 && $umur === null && $residu === null) {
            throw new FixedAssetException('Isi tambahan harga, umur baru, atau residu baru.', 'no_change');
        }

        $akunId = array_key_exists('akun_sumber_id', $data) ? $data['akun_sumber_id'] : $existing?->akun_sumber_id;
        $akunId = $akunId !== null ? (int) $akunId : null;
        if (Money::cmp($tambah, '0') > 0) {
            $this->assertSourceAccount($akunId);
        } else {
            $akunId = null; // koreksi tanpa renovasi: tanpa jurnal
        }

        $alasan = trim((string) ($data['alasan'] ?? $existing?->alasan ?? ''));
        if ($alasan === '') {
            throw new FixedAssetException('Alasan perubahan wajib diisi.', 'reason_required');
        }

        return [
            'tanggal' => $tanggal, 'asset_id' => (int) $asset->getKey(), 'tambah_harga' => $tambah, 'umur_baru' => $umur, 'residu_baru' => $residu,
            'akun_sumber_id' => $akunId, 'alasan' => mb_substr($alasan, 0, 500), 'memo' => array_key_exists('memo', $data) ? $data['memo'] : $existing?->memo,
        ];
    }
}
