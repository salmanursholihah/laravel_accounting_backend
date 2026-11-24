<?php

namespace App\Http\Controllers\Hr;

use App\Services\Hr\Contacts\ContactService;

class ContactController extends BaseHrController
{
    protected function service(): object
    {
        return app(ContactService::class);
    }
}
