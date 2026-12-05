<?php

namespace App\Services\Ai;

use App\Services\Platform\Tenancy\CurrentCompany;
use DomainException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Konfigurasi Analisa AI per perusahaan. Kunci API disimpan terenkripsi (APP_KEY) dan tidak pernah dikembalikan utuh. */
class AiConfigService
{
    public const DEFAULT_MODEL = 'claude-sonnet-5-5';

    public function __construct(private CurrentCompany $current)
    {
    }

    public function rules(): array
    {
        return [
            'api_key' => ['sometimes', 'nullable', 'string', 'max:300'],
            'model' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/'],
            'status' => ['required', 'in:aktif,nonaktif'],
            'kirim_nama' => ['sometimes', 'boolean'],
        ];
    }

    public function row(?int $companyId = null): ?object
    {
        return DB::table('ai_configs')->where('company_id', $companyId ?? $this->current->id())->first();
    }

    /** Kunci milik perusahaan saja (tanpa cadangan platform). */
    public function ownKey(?int $companyId = null): ?string
    {
        $r = $this->row($companyId);

        return $r && $r->api_key_terenkripsi ? Crypt::decryptString($r->api_key_terenkripsi) : null;
    }

    /** Kunci yang dipakai memanggil AI: milik perusahaan, atau kunci bawaan platform (SA-3) bila ada dan aktif. */
    public function key(?int $companyId = null): ?string
    {
        return $this->ownKey($companyId) ?? app(\App\Services\Platform\Integrations\PlatformIntegrations::class)->aiDefaultKey();
    }

    /** @return array{model:string,status:string,kirim_nama:bool,api_key:?string} */
    public function show(): array
    {
        $r = $this->row();
        $key = $r ? $this->ownKey() : null; // kunci bawaan platform tidak pernah ditampilkan ke tenant

        return [
            'model' => $r->model ?? self::DEFAULT_MODEL,
            'status' => $r->status ?? 'nonaktif',
            'kirim_nama' => (bool) ($r->kirim_nama ?? false),
            'api_key' => $key ? str_repeat('•', 8) . substr($key, -4) : null,
        ];
    }

    public function save(array $d): void
    {
        $old = $this->ownKey();
        $key = ! empty($d['api_key']) ? trim($d['api_key']) : $old;
        if (($d['status'] ?? 'nonaktif') === 'aktif' && ! $key && ! app(\App\Services\Platform\Integrations\PlatformIntegrations::class)->aiDefaultKey()) {
            throw new DomainException('Kunci API wajib diisi untuk mengaktifkan Analisa AI.');
        }
        $now = now();
        $vals = [
            'api_key_terenkripsi' => $key ? Crypt::encryptString($key) : null,
            'model' => $d['model'], 'status' => $d['status'], 'kirim_nama' => ! empty($d['kirim_nama']), 'updated_at' => $now,
        ];
        $cid = $this->current->id();
        if ($this->row($cid)) {
            DB::table('ai_configs')->where('company_id', $cid)->update($vals);
        } else {
            DB::table('ai_configs')->insert($vals + ['company_id' => $cid, 'created_at' => $now]);
        }
    }
}
