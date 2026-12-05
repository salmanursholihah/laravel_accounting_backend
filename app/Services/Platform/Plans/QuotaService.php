<?php

namespace App\Services\Platform\Plans;

use App\Exceptions\QuotaException;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Penegakan kuota paket. Hanya menghitung baris/metadata (jumlah anggota, jumlah dokumen terposting), tidak membaca nilai uang.
 * Penegakan transaksi dicek sebelum transaksi posting dibuka: dua posting paralel pada batas bisa melebihi kuota satu-dua dokumen
 * (sengaja; kuota komersial, bukan kontrol akuntansi, dan tidak boleh menambah kunci di jalur posting).
 */
class QuotaService
{
    public function __construct(private PlanResolver $plans)
    {
    }

    public function usersUsed(int $companyId): int
    {
        $aktif = DB::table('company_users')->where('company_id', $companyId)->where('status', 'active')->count();
        $undangan = DB::table('user_invitations')->where('company_id', $companyId)->where('status', 'pending')->where('kedaluwarsa_pada', '>', now())->count();

        return $aktif + $undangan;
    }

    /** Dokumen terposting bulan berjalan (jurnal berbeda per sumber; pembalik void tidak dihitung; saldo awal dan penutup tidak dihitung). */
    public function txUsed(int $companyId): int
    {
        $dari = now()->startOfMonth()->toDateTimeString();

        return (int) DB::table('journals')->where('company_id', $companyId)
            ->whereNull('reversed_of_id')->where('is_opening', false)->where('is_closing', false)
            ->whereNotNull('source_type')->where('created_at', '>=', $dari)
            ->selectRaw('COUNT(DISTINCT source_type, source_id) AS n')->value('n');
    }

    /** @param int $sudahTerhitung slot yang sudah terhitung di pemakaian (undangan yang sedang diterima) */
    public function assertCanAddUser(int $companyId, int $sudahTerhitung = 0): void
    {
        $max = $this->plans->limit($companyId, 'max_users');
        if ($max !== null && $this->usersUsed($companyId) - $sudahTerhitung >= $max) {
            throw new QuotaException("Batas pengguna paket tercapai ({$max}). Hubungi pengelola platform untuk menaikkan paket.", 'users');
        }
    }

    public function assertCanPost(int $companyId): void
    {
        $max = $this->plans->limit($companyId, 'max_tx_month');
        if ($max !== null && $this->txUsed($companyId) >= $max) {
            throw new QuotaException("Batas transaksi bulan ini pada paket tercapai ({$max}). Hubungi pengelola platform untuk menaikkan paket.", 'transactions');
        }
    }

    /** Perusahaan per akun pemilik: batas yang dipakai = yang terbesar di antara paket perusahaan miliknya (atau paket bawaan bila belum punya). */
    public function assertCanCreateCompany(User $owner): void
    {
        $ownerRoleId = DB::table('roles')->whereNull('company_id')->where('nama', 'Owner')->where('is_sistem', true)->value('id');
        $ids = DB::table('company_users as cu')->join('companies as c', 'c.id', '=', 'cu.company_id')
            ->where('cu.user_id', $owner->getKey())->where('cu.role_id', $ownerRoleId)->where('cu.status', 'active')
            ->where('c.status', '!=', 'closed')->pluck('cu.company_id');
        if ($ids->isEmpty()) {
            return;
        }

        $limits = $ids->map(fn ($id) => $this->plans->limit((int) $id, 'max_companies'));
        if ($limits->contains(null)) { // salah satu paket/legacy tanpa batas
            return;
        }
        $max = (int) $limits->max();
        if ($ids->count() >= $max) {
            throw new QuotaException("Batas jumlah perusahaan per akun pada paket tercapai ({$max}).", 'companies');
        }
    }

    public function assertFileSize(int $companyId, int $bytes): void
    {
        $mb = $this->plans->limit($companyId, 'max_file_mb');
        if ($mb !== null && $bytes > $mb * 1024 * 1024) {
            throw new QuotaException("Ukuran berkas melebihi batas paket ({$mb} MB).", 'file');
        }
    }

    /**
     * Perusahaan aktif yang pemakaian penggunanya atau transaksinya >= $rasio dari batas paket. Maksimal $batas perusahaan terbaru
     * (angka agregat saja). Dua query berkelompok, bukan satu per perusahaan.
     *
     * @return list<array{company_id:int, nama:string, pengguna:string, transaksi:string}>
     */
    public function nearLimit(float $rasio = 0.8, int $batas = 500): array
    {
        $companies = DB::table('companies')->where('status', 'active')->orderByDesc('id')->limit($batas)->get(['id', 'nama']);
        if ($companies->isEmpty()) {
            return [];
        }
        $ids = $companies->pluck('id');
        $users = DB::table('company_users')->whereIn('company_id', $ids)->where('status', 'active')->groupBy('company_id')->selectRaw('company_id, COUNT(*) n')->pluck('n', 'company_id');
        $tx = DB::table('journals')->whereIn('company_id', $ids)->whereNull('reversed_of_id')->where('is_opening', false)->where('is_closing', false)
            ->whereNotNull('source_type')->where('created_at', '>=', now()->startOfMonth()->toDateTimeString())
            ->groupBy('company_id')->selectRaw('company_id, COUNT(DISTINCT source_type, source_id) n')->pluck('n', 'company_id');

        $out = [];
        foreach ($companies as $c) {
            $p = $this->plans->for((int) $c->id)['plan'];
            if (! $p) {
                continue;
            }
            $u = (int) ($users[$c->id] ?? 0);
            $t = (int) ($tx[$c->id] ?? 0);
            $uHit = $p->max_users !== null && $p->max_users > 0 && $u >= $p->max_users * $rasio;
            $tHit = $p->max_tx_month !== null && $p->max_tx_month > 0 && $t >= $p->max_tx_month * $rasio;
            if ($uHit || $tHit) {
                $out[] = ['company_id' => (int) $c->id, 'nama' => $c->nama, 'pengguna' => $u . '/' . ($p->max_users ?? '∞'), 'transaksi' => $t . '/' . ($p->max_tx_month ?? '∞')];
            }
        }

        return $out;
    }
}
