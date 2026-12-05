<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * Urutan: role & hak -> perusahaan demo (template manufaktur) -> perbaikan akun default semua perusahaan
 * -> pengguna per role -> data demo manufaktur (master stok, kontak, saldo awal stok).
 * Semua seeder idempoten dan menolak berjalan di production (kecuali RbacSeeder + BackfillSystemAccountsSeeder).
 *
 * Jalankan: php artisan db:seed
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RbacSeeder::class,
            DemoSeeder::class,
            BackfillSystemAccountsSeeder::class,
            RoleTestUsersSeeder::class,
            ManufacturingDemoSeeder::class,
        ]);
    }
}
