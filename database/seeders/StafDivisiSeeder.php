<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Data uji RAB (khusus development): role "Staf Divisi", Divisi A dan B,
 * dua user staf, dan Admin uji ditautkan ke Divisi A.
 * Aman dijalankan berulang (tidak membuat data ganda).
 *
 * Jalankan: php artisan db:seed --class=StafDivisiSeeder
 */
class StafDivisiSeeder extends Seeder
{
    private int $companyId = 0;                   // dicari saat dijalankan: PT Maju Jaya, atau perusahaan pertama
    private const ROLE_NAMA = 'Staf Divisi';
    private const AKSI = ['view', 'create', 'update', 'print']; // tanpa delete/export
    private const PASSWORD = 'password';          // ganti kalau perlu, hanya untuk development

    public function run(): void
    {
        $this->companyId = (int) (DB::table('companies')->where('nama', 'PT Maju Jaya')->value('id') ?? DB::table('companies')->orderBy('id')->value('id'));
        if ($this->companyId === 0) {
            $this->command?->error('Belum ada perusahaan di database. Seeder dihentikan, tidak ada data yang ditulis.');

            return;
        }
        $this->command?->info("Memakai perusahaan id {$this->companyId}.");

        DB::transaction(function () {
            $now = now();
            $pembuat = (int) DB::table('users')->where('email', 'owner@kasira.test')->value('id');

            $divA = $this->divisi('DIV-A', 'Divisi A', $pembuat, $now);
            $divB = $this->divisi('DIV-B', 'Divisi B', $pembuat, $now);

            $roleId = $this->role($now);
            $this->hak($roleId);

            $stafA = $this->user('Uji Staf A', 'staf.a@kasira.test', $now);
            $stafB = $this->user('Uji Staf B', 'staf.b@kasira.test', $now);
            $this->tautkan($stafA, $roleId, $divA, $now);
            $this->tautkan($stafB, $roleId, $divB, $now);

            // Admin uji tertaut ke Divisi A (syarat alur Review Admin).
            $adminId = (int) DB::table('users')->where('email', 'admin@kasira.test')->value('id');
            if ($adminId) {
                DB::table('company_users')
                    ->where('company_id', $this->companyId)->where('user_id', $adminId)
                    ->update(['division_id' => $divA, 'updated_at' => $now]);
            }
        });

        $this->command?->info('Selesai. Login staf: staf.a@kasira.test / staf.b@kasira.test, password: ' . self::PASSWORD);
    }

    private function divisi(string $kode, string $nama, int $pembuat, $now): int
    {
        $kolom = Schema::getColumnListing('divisions');
        $q = DB::table('divisions')->where('kode', $kode);
        if (in_array('company_id', $kolom, true)) {
            $q->where('company_id', $this->companyId);
        }
        if ($id = $q->value('id')) {
            return (int) $id;
        }

        $baris = [
            'company_id' => $this->companyId,
            'kode' => $kode,
            'nama' => $nama,
            'is_aktif' => 1,
            'created_by' => $pembuat ?: null,
            'updated_by' => $pembuat ?: null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        return (int) DB::table('divisions')->insertGetId(array_intersect_key($baris, array_flip($kolom)));
    }

    private function role($now): int
    {
        $id = DB::table('roles')->where('nama', self::ROLE_NAMA)->where('company_id', $this->companyId)->value('id');
        if ($id) {
            return (int) $id;
        }

        return (int) DB::table('roles')->insertGetId([
            'company_id' => $this->companyId,
            'nama' => self::ROLE_NAMA,
            'is_sistem' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function hak(int $roleId): void
    {
        $ids = DB::table('permissions')
            ->where('fitur', 'pengajuan_anggaran')->whereIn('aksi', self::AKSI)->pluck('id');

        foreach ($ids as $pid) {
            DB::table('role_permissions')->updateOrInsert(
                ['role_id' => $roleId, 'permission_id' => $pid],
                ['hanya_miliknya' => 0, 'nilai_batas' => null],
            );
        }
    }

    private function user(string $nama, string $email, $now): int
    {
        if ($id = DB::table('users')->where('email', $email)->value('id')) {
            return (int) $id;
        }
        // Status disalin dari Admin uji supaya pasti memakai nilai yang dikenal aplikasi.
        $status = DB::table('users')->where('email', 'admin@kasira.test')->value('status') ?? 'active';

        return (int) DB::table('users')->insertGetId([
            'public_id' => (string) Str::ulid(),
            'name' => $nama,
            'email' => $email,
            'email_verified_at' => $now,
            'password' => Hash::make(self::PASSWORD),
            'status' => $status,
            'is_admin_platform' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    private function tautkan(int $userId, int $roleId, int $divisiId, $now): void
    {
        $ada = DB::table('company_users')->where('company_id', $this->companyId)->where('user_id', $userId)->first();
        if ($ada) {
            DB::table('company_users')->where('id', $ada->id)
                ->update(['role_id' => $roleId, 'status' => 'active', 'division_id' => $divisiId, 'updated_at' => $now]);

            return;
        }
        DB::table('company_users')->insert([
            'company_id' => $this->companyId,
            'user_id' => $userId,
            'role_id' => $roleId,
            'branch_id' => null,
            'status' => 'active',
            'division_id' => $divisiId,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }
}
