<?php

namespace App\Http\Controllers\Api\Integration;

use App\Http\Controllers\Controller;
use App\Services\Integration\IntegrationConfigService;
use App\Services\Integration\MidtransNotificationHandler;
use App\Services\Integration\PaymentLinkService;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IntegrationController extends Controller
{
    public function show(IntegrationConfigService $s): JsonResponse
    {
        return response()->json(['data' => $s->show()]);
    }

    public function save(Request $r, IntegrationConfigService $s): JsonResponse
    {
        return response()->json(['data' => $s->save($r->validate($s->rules()))]);
    }

    public function createLink(Request $r, PaymentLinkService $s): JsonResponse
    {
        $d = $r->validate(['invoice_id' => ['required', 'integer']]);

        return response()->json(['data' => $s->create((int) $d['invoice_id'], $r->user())], 201);
    }

    public function links(Request $r, PaymentLinkService $s): JsonResponse
    {
        $d = $r->validate(['invoice_id' => ['required', 'integer']]);

        return response()->json(['data' => $s->list((int) $d['invoice_id'])]);
    }

    /** Pencocokan ulang: tanya status ke Midtrans lalu proses seperti webhook (aman diulang; juga mengulang yang perlu_tinjauan). */
    public function sync(int $id, CurrentCompany $cur, IntegrationConfigService $cfg, MidtransNotificationHandler $h): JsonResponse
    {
        $t = DB::table('payment_gateway_transactions')->where('company_id', $cur->id())->where('provider', 'midtrans')->where('id', $id)->first()
            ?? abort(404);
        $adapter = $cfg->adapter($cur->id());
        $p = $adapter->status($t->order_id);
        if (! $adapter->validSignature($p)) {
            throw new DomainException('Tanda tangan status Midtrans tidak valid.');
        }
        if ($t->status === 'perlu_tinjauan') {
            DB::table('payment_gateway_transactions')->where('id', $t->id)->update(['status' => 'pending', 'updated_at' => now()]);
        }
        [, $body] = $h->process($cur->id(), $p, false);

        return response()->json(['data' => $body]);
    }
}
