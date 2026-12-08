<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Password di-hash otomatis oleh cast 'hashed' di model User.
        $owner = User::updateOrCreate(
            ['email' => 'owner@kosaudit.test'],
            [
                'name' => 'Pemilik Kos',
                'phone' => '081200000001',
                'role' => UserRole::Owner,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        $tenant = User::updateOrCreate(
            ['email' => 'tenant@kosaudit.test'],
            [
                'name' => 'Budi Penghuni',
                'phone' => '081200000002',
                'role' => UserRole::Tenant,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        // Akun demo langsung aktif agar bisa login setelah migrate:fresh --seed.
        // (activated_at sengaja tidak fillable, jadi diisi lewat forceFill.)
        foreach ([$owner, $tenant] as $user) {
            if ($user->activated_at === null) {
                $user->forceFill(['activated_at' => now()])->save();
            }
        }
    }
}
