<?php

namespace App\Modules\Stock\Opname;

use App\Models\User;
use App\Modules\Accounting\Approval\ApprovalService;
use App\Modules\Accounting\Periods\PeriodService;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Stock\Models\StockOpnameOrder;
use App\Modules\Stock\Models\StockOpnameOrderLine;
use App\Modules\Stock\Models\StockOpnameResult;
use App\Modules\Stock\Models\StockOpnameResultLine;
use App\Modules\Stock\StockException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Draft Hasil Stok Opname. Satu Perintah (berjalan) hanya boleh punya satu Hasil yang belum void. Barang hanya dari
 * baris Perintah; barang yang tidak dikirim dianggap belum dihitung (dilewati), bukan nol. selisih = fisik - sistem
 * (snapshot Perintah). Posting (butuh approval, lihat INSTALL_B4) membuat mutasi stok dan jurnal seperti Penyesuaian.
 */
class OpnameResultService
{
    public const DOC = 'stock_opname_result';

    public function __construct(private AuditLogger $audit, private PeriodService $periods)
    {
    }

    public function rules(): array
    {
        return [
            'order_id' => ['required', 'integer'],
            'tanggal' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:500'],
            'version' => ['sometimes', 'integer', 'min:1'],
            'lines' => ['required', 'array', 'min:1', 'max:2000'],
            'lines.*.item_id' => ['required', 'integer'],
            'lines.*.qty_fisik' => ['required', 'regex:/^\d{1,14}(\.\d{1,4})?$/'],
            'lines.*.harga_satuan' => ['nullable', 'regex:/^\d{1,15}(\.\d{1,4})?$/'],
            'lines.*.deskripsi' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function find(int $id): StockOpnameResult
    {
        return StockOpnameResult::query()->findOrFail($id)->load('lines');
    }

    public function create(array $data, User $user): StockOpnameResult
    {
        return DB::transaction(function () use ($data, $user) {
            [$header, $lines] = $this->prepare($data, null);
            $doc = StockOpnameResult::create($header + ['status' => 'draft', 'version' => 1, 'created_by' => $user->getKey(), 'updated_by' => $user->getKey()]);
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'create', null, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function update(int $id, array $data, User $user): StockOpnameResult
    {
        return DB::transaction(function () use ($id, $data, $user) {
            $doc = StockOpnameResult::query()->lockForUpdate()->findOrFail($id);
            $doc = app(ApprovalService::class)->releaseIfPending($doc, self::DOC);
            $this->assertDraft($doc);
            if (isset($data['version']) && (int) $data['version'] !== (int) $doc->version) {
                throw StockException::conflict();
            }
            if ((int) $data['order_id'] !== (int) $doc->order_id) {
                throw StockException::invalid('Perintah Stok Opname tidak bisa diganti. Hapus draf lalu buat baru.', 'order_locked');
            }

            [$header, $lines] = $this->prepare($data, (int) $doc->getKey());
            $before = $doc->only(['tanggal', 'memo']);
            $doc->forceFill($header + ['version' => (int) $doc->version + 1, 'updated_by' => $user->getKey()])->save();
            StockOpnameResultLine::query()->where('result_id', $doc->getKey())->delete();
            $this->writeLines($doc, $lines);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'update', $before, $header + ['lines' => $lines], null, null, (int) $user->getKey());

            return $doc->load('lines');
        });
    }

    public function delete(int $id, User $user): void
    {
        DB::transaction(function () use ($id, $user) {
            $doc = StockOpnameResult::query()->lockForUpdate()->findOrFail($id);
            $this->assertDraft($doc);
            $this->audit->log(self::DOC, (int) $doc->getKey(), 'delete', $doc->getAttributes(), null, null, null, (int) $user->getKey());
            StockOpnameResultLine::query()->where('result_id', $doc->getKey())->delete();
            $doc->delete();
        });
    }

    private function assertDraft(StockOpnameResult $doc): void
    {
        if ($doc->status !== 'draft') {
            throw StockException::invalid('Dokumen yang sudah diposting atau dibatalkan tidak bisa diubah atau dihapus. Gunakan Void.', 'not_draft');
        }
    }

    /** Harus dipanggil di dalam transaksi (mengunci baris Perintah). @return array{0: array, 1: list<array>} */
    private function prepare(array $d, ?int $selfId): array
    {
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();
        $this->periods->assertPostable($tanggal);

        $order = StockOpnameOrder::query()->lockForUpdate()->find((int) $d['order_id']);
        if (! $order) {
            throw StockException::invalid('Perintah Stok Opname tidak ditemukan.', 'order_not_found');
        }
        if ($order->status !== 'berjalan') {
            throw StockException::invalid("Perintah {$order->nomor} berstatus {$order->status}; hanya yang berjalan yang bisa dibuatkan hasil.", 'order_not_running');
        }
        if ($tanggal < $order->tanggal->toDateString()) {
            throw StockException::invalid('Tanggal hasil tidak boleh lebih awal dari tanggal perintah.', 'date_before_order');
        }
        $aktif = StockOpnameResult::query()->where('order_id', $order->getKey())->where('status', '<>', 'void')
            ->when($selfId, fn ($q) => $q->where('id', '<>', $selfId))->exists();
        if ($aktif) {
            throw StockException::invalid('Perintah ini sudah punya Hasil Stok Opname yang aktif.', 'order_has_result');
        }

        $sistem = StockOpnameOrderLine::query()->where('order_id', $order->getKey())->pluck('qty_sistem', 'item_id');
        $lines = [];
        $seen = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $n = $i + 1;
            $itemId = (int) $l['item_id'];
            if (! $sistem->has($itemId)) {
                throw StockException::invalid("Baris {$n}: barang tidak termasuk dalam Perintah {$order->nomor}.", 'item_not_in_order');
            }
            if (isset($seen[$itemId])) {
                throw StockException::invalid("Baris {$n}: barang dobel.", 'duplicate_item');
            }
            $seen[$itemId] = true;

            $fisik = bcadd((string) $l['qty_fisik'], '0', 4);
            $qs = bcadd((string) $sistem[$itemId], '0', 4);
            $selisih = bcsub($fisik, $qs, 4);
            $harga = $l['harga_satuan'] ?? null;
            if ($harga !== null && bccomp($selisih, '0', 4) <= 0) {
                throw StockException::invalid("Baris {$n}: harga satuan hanya untuk selisih plus.", 'line_price');
            }
            $lines[] = [
                'item_id' => $itemId, 'deskripsi' => $l['deskripsi'] ?? null, 'qty_sistem' => $qs, 'qty_fisik' => $fisik,
                'qty_selisih' => $selisih, 'harga_satuan' => $harga === null ? null : bcadd((string) $harga, '0', 4),
            ];
        }
        if ($lines === []) {
            throw StockException::invalid('Dokumen harus punya minimal satu baris.', 'no_lines');
        }

        return [['order_id' => (int) $order->getKey(), 'warehouse_id' => (int) $order->warehouse_id, 'tanggal' => $tanggal, 'memo' => $d['memo'] ?? null], $lines];
    }

    private function writeLines(StockOpnameResult $doc, array $lines): void
    {
        foreach ($lines as $i => $l) {
            StockOpnameResultLine::create(['result_id' => $doc->getKey(), 'line_no' => $i + 1] + $l);
        }
    }
}
