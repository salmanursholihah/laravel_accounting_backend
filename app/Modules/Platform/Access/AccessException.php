<?php

namespace App\Modules\Platform\Access;

use DomainException;
use Illuminate\Http\JsonResponse;

class AccessException extends DomainException
{
    public function __construct(string $message, private int $status = 422)
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => 'access_rule'], $this->status);
    }
}
