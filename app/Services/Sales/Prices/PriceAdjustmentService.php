<?php

namespace App\Services\Sales\Prices;

use App\Exceptions\MasterException;
use App\Models\PriceAdjustment;
use App\Models\PriceAdjustmentLine;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Penyesuaian Harga/Diskon: header (nama, masa berlaku, berlaku untuk) + baris (barang, kategori pelanggan, harga, diskon %, qty minimum).
 * Berlaku untuk: semua pelanggan atau per kategori pelanggan (skema belum punya kolom pelanggan perorangan).
 * Setiap baris wajib mengisi harga khusus atau diskon. Ubah = ganti seluruh baris.
 */
class PriceAdjustmentService
{
    public const SCOPES = ['semua' => 'Semua pelanggan', 'kategori_pelanggan' => 'Per kategori pelanggan'];

    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function rules(): array
    {
        return [
            'nama' => ['required', 'string', 'max:150'],
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
            'berlaku_untuk' => ['required', 'in:semua,kategori_pelanggan'],
            'is_aktif' => ['sometimes', 'boolean'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.customer_category_id' => ['nullable', 'integer'],
            'lines.*.harga' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'lines.*.diskon_persen' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.qty_minimum' => ['nullable', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
        ];
    }

    /** @return Collection<int, PriceAdjustment> */
    public function list(array $f = []): Collection
    {
        $q = PriceAdjustment::query()->withCount('lines')->orderByDesc('id');
        if (! empty($f['q'])) {
            $q->where('nama', 'like', '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%');
        }
        if (isset($f['is_aktif'])) {
            $q->where('is_aktif', (bool) $f['is_aktif']);
        }

        return $q->limit(500)->get();
    }

    public function find(int $id): PriceAdjustment
    {
        return PriceAdjustment::query()->with('lines')->findOrFail($id);
    }

    public function create(array $data, ?User $user = null): PriceAdjustment
    {
        [$header, $lines] = $this->prepare($data);
        $uid = $user?->getKey();

        return DB::transaction(function () use ($header, $lines, $uid) {
            $m = PriceAdjustment::create($header + ['is_aktif' => $header['is_aktif'] ?? true, 'created_by' => $uid, 'updated_by' => $uid]);
            $this->writeLines($m, $lines, $uid);
            $this->audit->log('price_adjustment', (int) $m->getKey(), 'create', null, $header + ['baris' => count($lines)], null, null, $uid);

            return $m->load('lines');
        });
    }

    public function update(int $id, array $data, ?User $user = null): PriceAdjustment
    {
        $m = $this->find($id);
        [$header, $lines] = $this->prepare($data);
        $uid = $user?->getKey();

        return DB::transaction(function () use ($m, $header, $lines, $uid) {
            $m->forceFill($header + ['updated_by' => $uid])->save();
            PriceAdjustmentLine::query()->where('price_adjustment_id', $m->getKey())->delete();
            $this->writeLines($m, $lines, $uid);
            $this->audit->log('price_adjustment', (int) $m->getKey(), 'update', null, $header + ['baris' => count($lines)], null, null, $uid);

            return $m->load('lines');
        });
    }

    public function delete(int $id, ?User $user = null): void
    {
        $m = $this->find($id);
        DB::transaction(function () use ($m, $user) {
            PriceAdjustmentLine::query()->where('price_adjustment_id', $m->getKey())->delete();
            $m->delete();
            $this->audit->log('price_adjustment', (int) $m->getKey(), 'delete', ['nama' => $m->nama], null, null, null, $user?->getKey());
        });
    }

    private function prepare(array $data): array
    {
        $cid = $this->current->id();
        $scope = $data['berlaku_untuk'];
        $lines = [];
        foreach (array_values($data['lines']) as $i => $l) {
            $n = $i + 1;
            $harga = filled($l['harga'] ?? null) ? (string) $l['harga'] : null;
            $diskon = filled($l['diskon_persen'] ?? null) ? (string) $l['diskon_persen'] : '0';
            if ($harga === null && (float) $diskon <= 0) {
                throw new MasterException("Baris {$n}: isi harga khusus atau diskon.");
            }
            $cat = $scope === 'kategori_pelanggan' ? (int) ($l['customer_category_id'] ?? 0) : 0;
            if ($scope === 'kategori_pelanggan' && $cat === 0) {
                throw new MasterException("Baris {$n}: pilih kategori pelanggan.");
            }
            if (! DB::table('items')->where('company_id', $cid)->where('id', (int) $l['item_id'])->exists()) {
                throw new MasterException("Baris {$n}: barang tidak ditemukan.");
            }
            if ($cat && ! DB::table('customer_categories')->where('company_id', $cid)->where('id', $cat)->exists()) {
                throw new MasterException("Baris {$n}: kategori pelanggan tidak ditemukan.");
            }
            $lines[] = [
                'item_id' => (int) $l['item_id'], 'customer_category_id' => $cat ?: null, 'harga' => $harga,
                'diskon_persen' => $diskon, 'qty_minimum' => filled($l['qty_minimum'] ?? null) ? (string) $l['qty_minimum'] : '0',
            ];
        }
        $header = [
            'nama' => trim($data['nama']), 'tanggal_mulai' => $data['tanggal_mulai'] ?? null, 'tanggal_selesai' => $data['tanggal_selesai'] ?? null,
            'berlaku_untuk' => $scope,
        ];
        if (array_key_exists('is_aktif', $data)) {
            $header['is_aktif'] = (bool) $data['is_aktif'];
        }

        return [$header, $lines];
    }

    private function writeLines(PriceAdjustment $m, array $lines, $uid): void
    {
        foreach ($lines as $l) {
            PriceAdjustmentLine::create($l + ['price_adjustment_id' => $m->getKey(), 'created_by' => $uid, 'updated_by' => $uid]);
        }
    }
}
