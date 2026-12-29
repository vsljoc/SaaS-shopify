<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class BootstrapAdmin extends Command
{
    protected $signature = 'platform:bootstrap-admin {email : Email for a new initial super administrator}';

    protected $description = 'Create the first super admin interactively; never promote or overwrite an existing account';

    public function handle(): int
    {
        if (tenancy()->initialized || ! $this->input->isInteractive()) {
            $this->error('Run interactively outside a tenant context.');

            return self::FAILURE;
        }

        $email = strtolower(trim((string) $this->argument('email')));
        $users = User::on(config('tenancy.database.central_connection'));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Enter a valid email address.');

            return self::FAILURE;
        }
        if ((clone $users)->where('role', 'super_admin')->exists() || (clone $users)->where('email', $email)->exists()) {
            $this->error('A super admin or this email already exists. No account was changed.');

            return self::FAILURE;
        }

        $name = $this->ask('Administrator name');
        $password = $this->secret('Password (at least 16 characters)');
        $confirmation = $this->secret('Confirm password');
        $validation = Validator::make([
            'name' => $name, 'password' => $password, 'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string', 'min:16', 'max:72', 'confirmed'],
        ]);
        if ($validation->fails()) {
            foreach ($validation->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }
        if (! $this->confirm('Create this verified super administrator?', false)) {
            return self::FAILURE;
        }

        $user = new User;
        $user->setConnection(config('tenancy.database.central_connection'));
        $user->forceFill([
            'name' => $name, 'email' => $email, 'password' => $password,
            'role' => 'super_admin', 'email_verified_at' => now(),
        ])->save();
        $this->info('Initial super administrator created. Sign in using the normal login page.');

        return self::SUCCESS;
    }
}
