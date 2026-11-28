<?php

namespace App\Services\Integration;

use App\Services\Integration\Midtrans\MidtransAdapter;
use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Kredensial per perusahaan, terenkripsi (APP_KEY). Tidak pernah dikembalikan utuh ke klien. */
class IntegrationConfigService
{
    public function __construct(private CurrentCompany $current)
    {
    }

    public function rules(): array
    {
        return [
            'server_key' => ['sometimes', 'string', 'max:200'], 'client_key' => ['sometimes', 'string', 'max:200'],
            'mode' => ['required', 'in:sandbox,live'], 'status' => ['required', 'in:aktif,nonaktif'],
            'bank_account_id' => ['required', 'integer'],
        ];
    }

    public function row(int $companyId): ?object
    {
        return DB::table('integration_configs')->where('company_id', $companyId)->where('provider', 'midtrans')->first();
    }

    public function creds(int $companyId): array
    {
        $r = $this->row($companyId);

        return $r && $r->kredensial_terenkripsi ? (array) json_decode(Crypt::decryptString($r->kredensial_terenkripsi), true) : [];
    }

    public function show(): array
    {
        $r = $this->row($this->current->id());
        $c = $r ? $this->creds($this->current->id()) : [];
        $mask = fn (?string $s) => $s ? str_repeat('•', 8) . substr($s, -4) : null;

        return $r ? [
            'mode' => $r->mode, 'status' => $r->status, 'bank_account_id' => $r->bank_account_id,
            'server_key' => $mask($c['server_key'] ?? null), 'client_key' => $mask($c['client_key'] ?? null),
        ] : ['mode' => 'sandbox', 'status' => 'nonaktif', 'bank_account_id' => null, 'server_key' => null, 'client_key' => null];
    }

    public function save(array $d): array
    {
        $cid = $this->current->id();
        if (! DB::table('bank_accounts')->where('company_id', $cid)->where('id', (int) $d['bank_account_id'])->where('is_aktif', true)->exists()) {
            throw new DomainException('Rekening penerima tidak ditemukan atau nonaktif.');
        }
        $old = $this->creds($cid);
        $new = array_filter([
            'server_key' => $d['server_key'] ?? $old['server_key'] ?? null,
            'client_key' => $d['client_key'] ?? $old['client_key'] ?? null,
        ]);
        if (empty($new['server_key']) && $d['status'] === 'aktif') {
            throw new DomainException('Server key wajib diisi untuk mengaktifkan Midtrans.');
        }
        $vals = ['kredensial_terenkripsi' => Crypt::encryptString(json_encode($new)), 'mode' => $d['mode'], 'status' => $d['status'],
            'bank_account_id' => (int) $d['bank_account_id'], 'updated_at' => now()];
        DB::table('integration_configs')->updateOrInsert(['company_id' => $cid, 'provider' => 'midtrans'], $vals + ['created_at' => now()]);

        return $this->show();
    }

    /** Adapter untuk satu perusahaan; menolak bila belum aktif. */
    public function adapter(int $companyId): MidtransAdapter
    {
        $r = $this->row($companyId);
        $key = $this->creds($companyId)['server_key'] ?? null;
        if (! $r || $r->status !== 'aktif' || ! $key) {
            throw new DomainException('Integrasi Midtrans belum aktif untuk perusahaan ini.');
        }

        return new MidtransAdapter($key, $r->mode);
    }
}
