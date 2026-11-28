<?php

namespace App\Services\Purchasing\Prices;

use App\Exceptions\MasterException;
use App\Models\SupplierPrice;
use App\Models\User;
use App\Services\Platform\Audit\AuditLogger;
use App\Services\Platform\Tenancy\CurrentCompany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Harga beli per pemasok per barang dengan masa berlaku. Kunci unik: pemasok + barang + berlaku dari. Pemasok dan barang tidak bisa diubah setelah dibuat. */
class SupplierPriceService
{
    public function __construct(private CurrentCompany $current, private AuditLogger $audit)
    {
    }

    public function rules(bool $create): array
    {
        return [
            'contact_id' => $create ? ['required', 'integer'] : ['prohibited'],
            'item_id' => $create ? ['required', 'integer'] : ['prohibited'],
            'harga_beli' => ['required', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'berlaku_dari' => ['required', 'date'],
            'berlaku_sampai' => ['nullable', 'date', 'after_or_equal:berlaku_dari'],
        ];
    }

    /** @return Collection<int, SupplierPrice> */
    public function list(array $f = []): Collection
    {
        $q = SupplierPrice::query()->orderBy('contact_id')->orderBy('item_id')->orderByDesc('berlaku_dari');
        foreach (['contact_id', 'item_id'] as $c) {
            if (! empty($f[$c])) {
                $q->where($c, (int) $f[$c]);
            }
        }

        return $q->limit(500)->get();
    }

    public function find(int $id): SupplierPrice
    {
        return SupplierPrice::query()->findOrFail($id);
    }

    public function create(array $data, ?User $user = null): SupplierPrice
    {
        $cid = $this->current->id();
        if (! DB::table('suppliers')->where('company_id', $cid)->where('contact_id', (int) $data['contact_id'])->exists()) {
            throw new MasterException('Pemasok tidak ditemukan.');
        }
        if (! DB::table('items')->where('company_id', $cid)->where('id', (int) $data['item_id'])->exists()) {
            throw new MasterException('Barang tidak ditemukan.');
        }
        $row = [
            'contact_id' => (int) $data['contact_id'], 'item_id' => (int) $data['item_id'], 'harga_beli' => $data['harga_beli'],
            'berlaku_dari' => $data['berlaku_dari'], 'berlaku_sampai' => $data['berlaku_sampai'] ?? null,
        ];
        $this->assertUnique($row);
        $uid = $user?->getKey();

        return DB::transaction(function () use ($row, $uid) {
            $m = SupplierPrice::create($row + ['kode_mata_uang' => 'IDR', 'created_by' => $uid, 'updated_by' => $uid]);
            $this->audit->log('supplier_price', (int) $m->getKey(), 'create', null, $row, null, null, $uid);

            return $m;
        });
    }

    public function update(int $id, array $data, ?User $user = null): SupplierPrice
    {
        $m = $this->find($id);
        $m->fill([
            'harga_beli' => $data['harga_beli'], 'berlaku_dari' => $data['berlaku_dari'], 'berlaku_sampai' => $data['berlaku_sampai'] ?? null,
        ]);
        $this->assertUnique(['contact_id' => $m->contact_id, 'item_id' => $m->item_id, 'berlaku_dari' => $data['berlaku_dari']], $id);
        $dirty = $m->getDirty();
        if (! $dirty) {
            return $m;
        }
        $uid = $user?->getKey();

        return DB::transaction(function () use ($m, $dirty, $uid) {
            $before = array_intersect_key($m->getOriginal(), $dirty);
            $m->updated_by = $uid;
            $m->save();
            $this->audit->log('supplier_price', (int) $m->getKey(), 'update', $before, $dirty, null, null, $uid);

            return $m->fresh();
        });
    }

    public function delete(int $id, ?User $user = null): void
    {
        $m = $this->find($id);
        DB::transaction(function () use ($m, $user) {
            $snap = $m->only(['contact_id', 'item_id', 'harga_beli', 'berlaku_dari']);
            $m->delete();
            $this->audit->log('supplier_price', (int) $m->getKey(), 'delete', $snap, null, null, null, $user?->getKey());
        });
    }

    private function assertUnique(array $row, ?int $exceptId = null): void
    {
        $q = SupplierPrice::query()->where('contact_id', $row['contact_id'])->where('item_id', $row['item_id'])->whereDate('berlaku_dari', $row['berlaku_dari']);
        if ($exceptId) {
            $q->where('id', '!=', $exceptId);
        }
        if ($q->exists()) {
            throw new MasterException('Sudah ada harga untuk pemasok dan barang ini pada tanggal berlaku yang sama.');
        }
    }
}
