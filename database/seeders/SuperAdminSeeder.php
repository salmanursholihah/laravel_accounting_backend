<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $user = User::updateOrCreate(
            ['email' => env('SUPERADMIN_EMAIL', 'admin@example.com')],
            [
                'name'              => 'Super Admin',
                'password'          => Hash::make(env('SUPERADMIN_PASSWORD')),
                'email_verified_at' => now(),
            ]
        );

        // Kalau pakai Spatie Laravel Permission:
        // $user->assignRole('super-admin');
    }
}
