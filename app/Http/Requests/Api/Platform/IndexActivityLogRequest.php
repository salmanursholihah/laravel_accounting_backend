<?php

namespace App\Http\Requests\Api\Platform;

use Illuminate\Foundation\Http\FormRequest;

/** Index ActivityLog (aturan dari ActivityLogController::index). */
class IndexActivityLogRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'user_id' => ['sometimes', 'integer'],
            'entity_type' => ['sometimes', 'string', 'max:60'],
            'entity_id' => ['sometimes', 'integer'],
            'aksi' => ['sometimes', 'string', 'max:40'],
            'dari' => ['sometimes', 'date'],
            'sampai' => ['sometimes', 'date', 'after_or_equal:dari'],
            'before_id' => ['sometimes', 'integer'],
            'limit' => ['sometimes', 'integer', 'between:10,100'],
        ];
    }
}
