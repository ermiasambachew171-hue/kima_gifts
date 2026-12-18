<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $password = (string) env('ADMIN_PASSWORD', 'ChangeThisPassword!');

        if (app()->isProduction() && ($password === 'ChangeThisPassword!' || str_starts_with($password, 'replace_with_') || strlen($password) < 16)) {
            throw new \RuntimeException('Set a unique ADMIN_PASSWORD of at least 16 characters before seeding in production.');
        }

        $admin = User::updateOrCreate(
            ['email' => env('ADMIN_EMAIL', 'admin@kimagifts.com')],
            [
                'name' => env('ADMIN_NAME', 'Kima Super Admin'),
                'phone' => env('ADMIN_PHONE', '+251911234567'),
                'country' => 'Ethiopia',
                'password' => Hash::make($password),
                'is_active' => true,
                'email_verified_at' => now(),
            ],
        );

        $admin->syncRoles(['super_admin']);
    }
}
