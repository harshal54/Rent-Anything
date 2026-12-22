<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $adminEmail = env('ADMIN_EMAIL', 'admin@rentanything.local');

        $admin = User::updateOrCreate(
            ['email' => $adminEmail],
            [
                'name' => 'Platform Admin',
                'mobile' => env('ADMIN_MOBILE', '+919999999999'),
                'password' => env('ADMIN_PASSWORD', 'Admin@12345!'),
                'status' => UserStatus::ACTIVE,
                'active_role' => UserRole::ADMIN,
                'email_verified_at' => now(),
            ]
        );

        $admin->assignRole(UserRole::ADMIN);
    }
}
