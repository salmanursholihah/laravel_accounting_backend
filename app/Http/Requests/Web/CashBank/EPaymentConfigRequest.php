<?php

namespace App\Http\Requests\Web\CashBank;

use App\Services\Integration\IntegrationConfigService;
use Illuminate\Foundation\Http\FormRequest;

/** Simpan konfigurasi Midtrans dari formulir Web. Kunci yang dikosongkan tidak dikirim, jadi kunci lama dipertahankan. */
class EPaymentConfigRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['server_key', 'client_key'] as $k) {
            if (! $this->filled($k)) {
                $this->request->remove($k);
            }
        }
    }

    public function rules(): array
    {
        return app(IntegrationConfigService::class)->rules();
    }

    public function attributes(): array
    {
        return ['server_key' => 'server key', 'client_key' => 'client key', 'bank_account_id' => 'rekening penerima'];
    }
}
