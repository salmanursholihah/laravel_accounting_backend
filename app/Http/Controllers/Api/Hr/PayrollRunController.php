<?php

namespace App\Http\Controllers\Api\Hr;

use App\Services\Hr\Payroll\PayrollService;

class PayrollRunController extends BaseHrController
{
    protected function service(): object
    {
        return app(PayrollService::class);
    }

    protected function out(mixed $r): mixed
    {
        return $this->service()->present($r, true);
    }
}
