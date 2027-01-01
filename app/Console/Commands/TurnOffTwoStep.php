<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TwoStepSignIn;
use Illuminate\Console\Command;

class TurnOffTwoStep extends Command
{
    protected $signature = 'account:two-step-off {email : The account of somebody who lost their phone and their recovery codes}';

    protected $description = 'Turn off two-step sign-in of one account, so its owner can sign in with the password';

    public function handle(TwoStepSignIn $steps): int
    {
        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();
        if ($user === null || ! $steps->on($user)) {
            $this->error('No account with this email address has two-step sign-in.');

            return self::FAILURE;
        }
        if (! $this->confirm('Did you make sure it is really '.$user->name.' who asks?', false)) {
            return self::FAILURE;
        }
        $steps->turnOff($user, 'Two-step sign-in was turned off on the server');
        $this->info('Off. They can sign in with their password and should set it up again.');

        return self::SUCCESS;
    }
}
