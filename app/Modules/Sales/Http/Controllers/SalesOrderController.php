<?php

namespace App\Modules\Sales\Http\Controllers;

use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Orders\AbstractSalesOrderService;
use App\Modules\Sales\Orders\SalesOrderService;

class SalesOrderController extends AbstractSalesOrderController
{
    public function __construct(private SalesOrderService $service)
    {
    }

    protected function service(): AbstractSalesOrderService
    {
        return $this->service;
    }

    protected function model(): string
    {
        return SalesOrder::class;
    }

    protected function extraColumns(): array
    {
        return ['tanggal_kirim_diminta', 'payment_term_id', 'salesperson_id'];
    }
}
