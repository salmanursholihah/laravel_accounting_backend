<?php

namespace App\Http\Controllers\Web\Trade;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\Accounting\Support\Money;
use App\Services\Platform\Access\PermissionChecker;
use App\Services\Platform\Tenancy\CurrentCompany;
use App\Services\Sales\Customers\CustomerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Info bantu di form dokumen (Tahap 7, P3): sisa limit kredit pelanggan, piutang jatuh tempo, serta stok dan HPP
 * per baris. Hanya membaca. HPP hanya untuk pemegang hak khusus lihat_hpp (Tahap 2 bagian 4).
 * Backend tetap yang memutuskan: ini hanya tampilan; validasi stok dan limit tetap di orkestrator posting.
 */
class FormAssistController extends Controller
{
    public function info(Request $request, CurrentCompany $current, CustomerService $customers, PermissionChecker $checker): JsonResponse
    {
        $cid = $current->id();
        $out = ['customer' => null, 'stock' => (object) []];

        if ($request->filled('contact_id') && $request->query('side') === 'sales') {
            $contactId = (int) $request->query('contact_id');
            $cust = Customer::query()->where('contact_id', $contactId)->first();
            if ($cust) {
                $outstanding = $customers->outstanding($contactId);
                $limit = (string) $cust->limit_kredit;
                $overdue = Money::round((string) DB::table('sales_invoices')->where('company_id', $cid)->where('contact_id', $contactId)
                    ->where('status', 'posted')->where('jatuh_tempo', '<', now()->toDateString())->sum('sisa_tagihan'));
                $out['customer'] = [
                    'limit' => Money::isZero($limit) ? null : $limit,
                    'piutang' => $outstanding,
                    'sisa_limit' => Money::isZero($limit) ? null : Money::sub($limit, $outstanding),
                    'piutang_jt' => $overdue,
                ];
            }
        }

        $withCost = $checker->can($request->user(), 'khusus', 'lihat_hpp');
        $pairs = collect((array) $request->query('p', []))->filter(fn ($v) => is_string($v) && preg_match('/^\d+:\d*$/', $v))->unique()->take(60);
        if ($pairs->isNotEmpty()) {
            $defaultWh = (int) (DB::table('warehouses')->where('company_id', $cid)->where('is_default', true)->value('id') ?? 0);
            $res = [];
            foreach ($pairs as $pair) {
                [$itemId, $whId] = explode(':', $pair) + [1 => ''];
                $wh = $whId !== '' ? (int) $whId : $defaultWh;
                $row = DB::table('stock_balances')->where('company_id', $cid)->where('item_id', (int) $itemId)->where('warehouse_id', $wh)->first();
                $item = DB::table('items')->where('company_id', $cid)->where('id', (int) $itemId)->first(['tipe']);
                $res[$pair] = [
                    'jasa' => $item && $item->tipe === 'jasa',
                    'qty' => $row ? (string) $row->qty_saldo : '0',
                    'hpp' => ($withCost && $row) ? (string) $row->hpp_rata_rata : null,
                ];
            }
            $out['stock'] = $res;
        }

        return response()->json($out);
    }
}
