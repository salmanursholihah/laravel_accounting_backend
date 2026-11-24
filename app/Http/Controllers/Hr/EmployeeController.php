<?php

namespace App\Http\Controllers\Hr;

use App\Services\Hr\Employees\EmployeeService;

class EmployeeController extends BaseHrController
{
    protected function service(): object
    {
        return app(EmployeeService::class);
    }
}
