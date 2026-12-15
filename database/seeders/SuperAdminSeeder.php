<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

class SuperAdminSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Define super admin credentials
        $email = (string) env('PLATFORM_SUPERADMIN_EMAIL', 'superadmin@salam.id');
        $name = 'Super Admin Platform';
        $password = env('PLATFORM_SUPERADMIN_PASSWORD');

        if (app()->isProduction() && empty($password)) {
            $this->command?->warn('SuperAdminSeeder dilewati di produksi: PLATFORM_SUPERADMIN_PASSWORD belum disetel.');
            return;
        }

        $password = (string) ($password ?: 'StrongPassword123!');

        $existing = User::where('email', $email)->first();
        if ($existing) {
            $existing->update([
                'role' => 'super_admin',
                'status' => 'active',
            ]);
            $this->command->info('Super admin role updated: ' . $email);
            return;
        }

        // Create the super admin user
        User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'super_admin',
            'status' => 'active',
        ]);

        $this->command->info('Super admin created: ' . $email);
    }
}
?>