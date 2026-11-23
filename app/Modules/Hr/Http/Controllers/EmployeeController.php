<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Modules\Hr\Employees\EmployeeService;

class EmployeeController extends BaseHrController
{
    protected function service(): object
    {
        return app(EmployeeService::class);
    }
}
