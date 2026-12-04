<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(RolesAndPermissionsSeeder::class);

        // Akun dev hanya untuk lingkungan lokal.
        if (app()->environment('local')) {
            $admin = User::updateOrCreate(
                ['email' => 'admin@test.test'],
                ['name' => 'Super Admin', 'password' => 'password', 'is_active' => true],
            );
            $admin->syncRoles('super_admin');

            $this->call(LandingShowcaseSeeder::class);
        }
    }
}
