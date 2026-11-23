<?php

namespace App\Modules\Hr\Http\Controllers;

use App\Modules\Hr\Contacts\ContactService;

class ContactController extends BaseHrController
{
    protected function service(): object
    {
        return app(ContactService::class);
    }
}
