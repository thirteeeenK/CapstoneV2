<?php

namespace Database\Seeders;

use App\Models\AdminModel;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AdminSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Bootstrap the first admin account on a fresh install.
     *
     * EMAIL / ADMIN_PASSWORD are only used when no admin exists yet. After that,
     * admins manage their own name, email, and password in Admin → Settings,
     * so re-running seeders never recreates an admin whose email was changed.
     */
    public function run(): void
    {
        if (AdminModel::query()->exists()) {
            $this->command?->info('Skipped admin seed — an admin account already exists.');

            return;
        }

        $email = env('EMAIL');
        if (! $email) {
            $this->command?->warn('Skipped admin seed — EMAIL env var not set.');

            return;
        }

        $password = env('ADMIN_PASSWORD') ?: Str::random(16);
        if (! env('ADMIN_PASSWORD')) {
            $this->command?->info("Admin created with random password: {$password}");
        }

        AdminModel::create([
            'email' => strtolower($email),
            'name' => 'Administrator',
            'password' => Hash::make($password),
        ]);
    }
}
