<?php

namespace App\Http\Requests\Api\Platform;

use Illuminate\Foundation\Http\FormRequest;

/** Invite CompanyUser (aturan dari CompanyUserController::invite). */
class InviteCompanyUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'email', 'max:190'],
            'role_id' => ['required', 'integer'],
        ];
    }
}
