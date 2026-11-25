<?php

namespace App\Http\Controllers\Api\Hr;

use App\Services\Hr\Contacts\ContactService;

class ContactController extends BaseHrController
{
    protected function service(): object
    {
        return app(ContactService::class);
    }
}
