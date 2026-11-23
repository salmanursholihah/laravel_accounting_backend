<?php

namespace App\Modules\Stock\Opname;

use App\Models\User;
use App\Modules\Accounting\Numbering\NumberingService;
use App\Modules\Platform\Audit\AuditLogger;
use App\Modules\Platform\Tenancy\CurrentCompany;
use App\Modules\Stock\Models\Item;
use App\Modules\Stock\Models\StockOpnameOrder;
use App\Modules\Stock\Models\StockOpnameOrderLine;
use App\Modules\Stock\Models\StockOpnameResult;
use App\Modules\Stock\Models\Warehouse;
use App\Modules\Stock\StockException;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Perintah Stok Opname: mencatat snapshot qty sistem per barang di satu gudang pada saat perintah dibuat. Tidak ada
 * stok maupun jurnal. Nomor diberikan saat dibuat (dokumen ini tidak diposting). Status: berjalan -> selesai (saat Hasil
 * diposting) atau batal. Hitung fisik dianggap dilakukan pada saat snapshot; mutasi sesudahnya tetap sah.
 */
class OpnameOrderService
{
    public const DOC = 'stock_opname_order';

    public function __construct(private CurrentCompany $current, private AuditLogger $audit, private NumberingService $numbering)
    {
    }

    public function rules(): array
    {
        return [
            'tanggal' => ['required', 'date'],
            'warehouse_id' => ['required', 'integer'],
            'catatan' => ['nullable', 'string', 'max:500'],
            'mode' => ['required', 'in:semua,pilihan'],
            'item_ids' => ['required_if:mode,pilihan', 'array', 'max:2000'],
            'item_ids.*' => ['integer'],
        ];
    }

    public function find(int $id): StockOpnameOrder
    {
        return StockOpnameOrder::query()->findOrFail($id)->load('lines');
    }

    public function create(array $d, User $user): StockOpnameOrder
    {
        $wh = Warehouse::query()->find((int) $d['warehouse_id']);
        if (! $wh) {
            throw StockException::invalid('Gudang tidak ditemukan.', 'warehouse_not_found');
        }
        if (! $wh->is_aktif) {
            throw StockException::inactive('Gudang', $wh->kode);
        }
        $tanggal = Carbon::parse($d['tanggal'])->toDateString();

        return DB::transaction(function () use ($d, $wh, $tanggal, $user) {
            $snap = $this->snapshot((int) $wh->getKey(), $d['mode'], $d['item_ids'] ?? []);
            if ($snap === []) {
                throw StockException::invalid('Tidak ada barang untuk dihitung di gudang ini.', 'no_lines');
            }

            $order = StockOpnameOrder::create([
                'nomor' => $this->numbering->next(self::DOC, $tanggal), 'tanggal' => $tanggal, 'status' => 'berjalan',
                'warehouse_id' => $wh->getKey(), 'catatan' => $d['catatan'] ?? null,
                'created_by' => $user->getKey(), 'updated_by' => $user->getKey(),
            ]);
            foreach ($snap as $itemId => $qty) {
                StockOpnameOrderLine::create(['order_id' => $order->getKey(), 'item_id' => $itemId, 'qty_sistem' => $qty]);
            }
            $this->audit->log(self::DOC, (int) $order->getKey(), 'create', null, ['nomor' => $order->nomor, 'warehouse_id' => $wh->getKey(), 'jumlah_barang' => count($snap)], null, null, (int) $user->getKey());

            return $order->load('lines');
        });
    }

    /** Batalkan perintah. Ditolak bila sudah ada Hasil yang belum void. */
    public function cancel(int $id, User $user): StockOpnameOrder
    {
        return DB::transaction(function () use ($id, $user) {
            $o = StockOpnameOrder::query()->lockForUpdate()->findOrFail($id);
            if ($o->status !== 'berjalan') {
                throw StockException::invalid('Hanya perintah yang masih berjalan yang bisa dibatalkan.', 'order_not_running');
            }
            if (StockOpnameResult::query()->where('order_id', $o->getKey())->where('status', '<>', 'void')->exists()) {
                throw StockException::invalid('Perintah ini sudah punya Hasil Stok Opname. Hapus atau void hasilnya dulu.', 'order_has_result');
            }
            $o->forceFill(['status' => 'batal', 'version' => (int) $o->version + 1, 'updated_by' => $user->getKey()])->save();
            $this->audit->log(self::DOC, (int) $o->getKey(), 'cancel', ['status' => 'berjalan'], ['status' => 'batal'], null, null, (int) $user->getKey());

            return $o->load('lines');
        });
    }

    /** @return array<int, string> item_id => qty_sistem */
    private function snapshot(int $whId, string $mode, array $itemIds): array
    {
        $cid = $this->current->id();
        $bal = DB::table('stock_balances')->where('company_id', $cid)->where('warehouse_id', $whId)->pluck('qty_saldo', 'item_id');

        if ($mode === 'semua') {
            $ids = $bal->filter(fn ($q) => bccomp((string) $q, '0', 4) !== 0)->keys()->all();
        } else {
            $ids = array_values(array_unique(array_map('intval', $itemIds)));
        }

        $items = Item::query()->whereIn('id', $ids)->get()->keyBy('id');
        $out = [];
        foreach ($ids as $id) {
            $item = $items->get($id);
            if (! $item || ! $item->isBarang()) {
                if ($mode === 'pilihan') {
                    throw StockException::invalid("Barang ID {$id} tidak ditemukan atau bertipe jasa.", 'not_stock_item');
                }
                continue;
            }
            if (! $item->is_aktif) {
                if ($mode === 'pilihan') {
                    throw StockException::inactive('Barang', $item->kode);
                }
                continue;
            }
            $out[(int) $id] = bcadd((string) ($bal[$id] ?? '0'), '0', 4);
        }
        ksort($out);

        return $out;
    }
}
