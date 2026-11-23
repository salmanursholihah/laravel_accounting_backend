<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Modules\Hr\Payroll\SalaryComponentService;

class SalaryComponentController extends BaseHrController
{
    protected function service(): object
    {
        return app(SalaryComponentService::class);
    }
}
