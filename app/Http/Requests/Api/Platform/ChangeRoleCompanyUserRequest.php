<?php

namespace App\Http\Requests\Api\Platform;

use Illuminate\Foundation\Http\FormRequest;

/** ChangeRole CompanyUser (aturan dari CompanyUserController::changeRole). */
class ChangeRoleCompanyUserRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'role_id' => ['required', 'integer'],
        ];
    }
}
