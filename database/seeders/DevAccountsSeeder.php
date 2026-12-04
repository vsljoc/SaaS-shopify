<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Local-only accounts for browser testing. Credentials come from the
 * gitignored .env (DEV_OWNER_*, DEV_SUPER_ADMIN_*), never from this file.
 *
 *   php artisan db:seed --class=DevAccountsSeeder
 */
class DevAccountsSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('DevAccountsSeeder runs only when APP_ENV=local.');
        }

        $accounts = [
            ['DEV_OWNER_EMAIL', 'DEV_OWNER_PASSWORD', 'Site Owner', 'customer_owner'],
            ['DEV_SUPER_ADMIN_EMAIL', 'DEV_SUPER_ADMIN_PASSWORD', 'Platform Admin', 'super_admin'],
        ];

        foreach ($accounts as [$emailKey, $passwordKey, $name, $role]) {
            $email = strtolower(trim((string) env($emailKey)));
            $password = (string) env($passwordKey);
            if ($email === '' || $password === '') {
                $this->command?->warn("Skipped {$role}: set {$emailKey} and {$passwordKey} in .env");
                continue;
            }

            $user = User::query()->firstOrNew(['email' => $email]);
            $user->forceFill([
                'name' => $user->name ?: $name,
                'password' => $password,
                'role' => $role,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            $this->command?->info("{$role}: {$email}");
        }
    }
}
