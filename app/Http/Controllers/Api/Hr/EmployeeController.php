<?php

namespace App\Http\Controllers\Api\Hr;

use App\Services\Hr\Employees\EmployeeService;

class EmployeeController extends BaseHrController
{
    protected function service(): object
    {
        return app(EmployeeService::class);
    }
}
