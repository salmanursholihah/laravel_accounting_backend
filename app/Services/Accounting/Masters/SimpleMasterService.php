<?php

namespace App\Services\Accounting\Masters;

use App\Exceptions\MasterException;
use App\Models\Account;
use App\Models\CustomerCategory;
use App\Models\FobTerm;
use App\Models\SalesCategory;
use App\Models\ShippingMethod;
use App\Models\SupplierCategory;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * CRUD master sederhana berkode+nama: Pengiriman, FOB, Kategori Pelanggan, Kategori Penjualan, Kategori Pemasok.
 * Kode unik per perusahaan dan tidak bisa diubah. Master yang sudah dipakai tidak dihapus fisik (FK RESTRICT): nonaktifkan saja.
 */
class SimpleMasterService
{
    /** resource => [model, label, fitur RBAC, jenis entitas audit] */
    public const RESOURCES = [
        'shipping-methods' => [ShippingMethod::class, 'Metode pengiriman', 'pengiriman', 'shipping_method'],
        'fob-terms' => [FobTerm::class, 'Syarat FOB', 'fob', 'fob_term'],
        'customer-categories' => [CustomerCategory::class, 'Kategori pelanggan', 'kategori_pelanggan', 'customer_category'],
        'sales-categories' => [SalesCategory::class, 'Kategori penjualan', 'kategori_penjualan', 'sales_category'],
        'supplier-categories' => [SupplierCategory::class, 'Kategori pemasok', 'kategori_pemasok', 'supplier_category'],
    ];

    /** Isian di luar kode/nama/is_aktif per jenis. */
    private const EXTRA = [
        'shipping-methods' => ['akun_biaya_id'],
        'fob-terms' => ['penanggung_jawab_kirim'],
        'customer-categories' => ['level_harga_default'],
    ];

    public function __construct(private AuditLogger $audit)
    {
    }

    public function rules(string $res, bool $create): array
    {
        $this->cfg($res);
        $rules = [
            'kode' => $create ? ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9._\-\/]+$/'] : ['prohibited'],
            'nama' => ['required', 'string', 'max:120'],
            'is_aktif' => ['sometimes', 'boolean'],
        ];

        return $rules + match ($res) {
            'shipping-methods' => ['akun_biaya_id' => ['nullable', 'integer']],
            'fob-terms' => ['penanggung_jawab_kirim' => ['required', 'in:penjual,pembeli']],
            'customer-categories' => ['level_harga_default' => ['nullable', 'integer', 'between:1,10']],
            default => [],
        };
    }

    /** @return Collection<int, Model> */
    public function list(string $res, array $f = []): Collection
    {
        $q = $this->model($res)::query()->orderBy('kode');
        if (! empty($f['q'])) {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $f['q']) . '%';
            $q->where(fn ($w) => $w->where('kode', 'like', $like)->orWhere('nama', 'like', $like));
        }
        if (isset($f['is_aktif'])) {
            $q->where('is_aktif', (bool) $f['is_aktif']);
        }

        return $q->limit(500)->get();
    }

    public function find(string $res, int $id): Model
    {
        return $this->model($res)::query()->findOrFail($id);
    }

    public function create(string $res, array $data, ?User $user = null): Model
    {
        $row = $this->normalize($res, $data) + ['kode' => trim((string) ($data['kode'] ?? ''))];
        if ($row['kode'] === '') {
            throw new MasterException('Kode wajib diisi.');
        }
        $label = $this->cfg($res)[1];
        if ($this->model($res)::query()->where('kode', $row['kode'])->exists()) {
            throw new MasterException("{$label} dengan kode '{$row['kode']}' sudah ada.");
        }
        $this->assertRules($res, $row);
        $uid = $user?->getKey();

        return DB::transaction(function () use ($res, $row, $uid) {
            $m = $this->model($res)::create($row + ['is_aktif' => true, 'created_by' => $uid, 'updated_by' => $uid]);
            $this->audit->log($this->cfg($res)[3], (int) $m->getKey(), 'create', null, $row, null, null, $uid);

            return $m;
        });
    }

    public function update(string $res, int $id, array $data, ?User $user = null): Model
    {
        $m = $this->find($res, $id);
        $row = $this->normalize($res, $data + $m->only(array_merge(['nama'], self::EXTRA[$res] ?? [])));
        $this->assertRules($res, $row);
        $m->fill($row + (array_key_exists('is_aktif', $data) ? ['is_aktif' => (bool) $data['is_aktif']] : []));
        $dirty = $m->getDirty();
        if (! $dirty) {
            return $m;
        }
        $uid = $user?->getKey();

        return DB::transaction(function () use ($res, $m, $dirty, $uid) {
            $before = array_intersect_key($m->getOriginal(), $dirty);
            $m->updated_by = $uid;
            $m->save();
            $this->audit->log($this->cfg($res)[3], (int) $m->getKey(), 'update', $before, $dirty, null, null, $uid);

            return $m->fresh();
        });
    }

    public function delete(string $res, int $id, ?User $user = null): void
    {
        $m = $this->find($res, $id);
        $label = $this->cfg($res)[1];

        DB::transaction(function () use ($res, $m, $label, $user) {
            try {
                $m->delete();
            } catch (QueryException $e) {
                if (($e->errorInfo[0] ?? null) === '23000') {
                    throw new MasterException("{$label} sudah dipakai data lain; nonaktifkan saja.");
                }
                throw $e;
            }
            $this->audit->log($this->cfg($res)[3], (int) $m->getKey(), 'delete', $m->only(['kode', 'nama']), null, null, null, $user?->getKey());
        });
    }

    private function normalize(string $res, array $d): array
    {
        $row = ['nama' => trim((string) ($d['nama'] ?? ''))];

        return $row + match ($res) {
            'shipping-methods' => ['akun_biaya_id' => ($d['akun_biaya_id'] ?? null) ? (int) $d['akun_biaya_id'] : null],
            'fob-terms' => ['penanggung_jawab_kirim' => (string) ($d['penanggung_jawab_kirim'] ?? '')],
            'customer-categories' => ['level_harga_default' => (int) ($d['level_harga_default'] ?? 1) ?: 1],
            default => [],
        };
    }

    private function assertRules(string $res, array $r): void
    {
        if ($r['nama'] === '') {
            throw new MasterException('Nama wajib diisi.');
        }
        if ($res === 'shipping-methods' && $r['akun_biaya_id'] !== null) {
            $a = Account::query()->find($r['akun_biaya_id']);
            if (! $a || $a->is_header || ! $a->is_aktif || ! in_array($a->tipe, ['expense', 'other_expense', 'cogs'], true)) {
                throw new MasterException('Akun biaya pengiriman harus akun beban/HPP yang aktif dan bukan akun induk.');
            }
        }
    }

    /** @return array{0:class-string<Model>,1:string,2:string,3:string} */
    private function cfg(string $res): array
    {
        return self::RESOURCES[$res] ?? throw new MasterException('Jenis master tidak dikenal.');
    }

    /** @return class-string<Model> */
    private function model(string $res): string
    {
        return $this->cfg($res)[0];
    }
}
