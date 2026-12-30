<?php

namespace Database\Seeders;

use App\Models\User;
use App\Models\UserSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = mb_strtolower(trim((string) env('ADMIN_EMAIL', 'admin@linguaai.app')));
        $password = (string) env('ADMIN_PASSWORD', '');

        if ($email === '' || $password === '') {
            $this->command?->warn('Skipping admin user seed: set ADMIN_EMAIL and ADMIN_PASSWORD first.');

            return;
        }

        if (strlen($password) < 8) {
            $this->command?->warn('Skipping admin user seed: ADMIN_PASSWORD must be at least 8 characters.');

            return;
        }

        $admin = User::firstOrNew(['email' => $email]);

        $admin->fill([
            'name' => env('ADMIN_NAME', 'LinguaAI Admin'),
            'role' => 'admin',
            'is_active' => true,
        ]);

        if (! $admin->exists) {
            $admin->password = Hash::make($password);
            $admin->email_verified_at = now();
        }

        $admin->save();

        UserSetting::firstOrCreate(['user_id' => $admin->id]);

        $this->command?->info("Admin user ready: {$email}");
    }
}
