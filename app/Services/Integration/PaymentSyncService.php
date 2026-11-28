<?php

namespace App\Services\Integration;

use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Pencocokan ulang satu transaksi Midtrans: tanya status ke Midtrans lalu proses seperti webhook (aman diulang; juga mengulang
 * yang perlu_tinjauan). Logika sama dengan IntegrationController::sync (API); dipakai halaman Web, API belum dialihkan.
 */
class PaymentSyncService
{
    public function __construct(private CurrentCompany $current, private IntegrationConfigService $cfg, private MidtransNotificationHandler $handler)
    {
    }

    /** @return array hasil proses (message) dari MidtransNotificationHandler::process */
    public function sync(int $id): array
    {
        $cid = $this->current->id();
        $t = DB::table('payment_gateway_transactions')->where('company_id', $cid)->where('provider', 'midtrans')->where('id', $id)->first()
            ?? throw (new ModelNotFoundException())->setModel('payment_gateway_transactions', [$id]);

        $adapter = $this->cfg->adapter($cid);
        $p = $adapter->status($t->order_id);
        if (! $adapter->validSignature($p)) {
            throw new DomainException('Tanda tangan status Midtrans tidak valid.');
        }
        if ($t->status === 'perlu_tinjauan') {
            DB::table('payment_gateway_transactions')->where('id', $t->id)->update(['status' => 'pending', 'updated_at' => now()]);
        }
        [, $body] = $this->handler->process($cid, $p, false);

        return $body;
    }
}
