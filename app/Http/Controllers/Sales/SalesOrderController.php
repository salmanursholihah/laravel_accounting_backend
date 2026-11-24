<?php

namespace App\Http\Controllers\Sales;

use App\Models\Sales\SalesOrder;
use App\Services\Sales\Orders\AbstractSalesOrderService;
use App\Services\Sales\Orders\SalesOrderService;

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
