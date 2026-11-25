<?php

namespace App\Http\Controllers\Api\Hr;

use App\Services\Hr\Payroll\SalaryComponentService;

class SalaryComponentController extends BaseHrController
{
    protected function service(): object
    {
        return app(SalaryComponentService::class);
    }
}
