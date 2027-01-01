<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AccountMerge;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Brings everybody's workspaces together in one account. Without --really it only tries, and takes it back at once. */
final class AccountMergeCommand extends Command
{
    protected $signature = 'accounts:merge {--user=* : Only these people (id or email)} {--really : Do it, after a backup} {--undo : Take it back} {--force : Do not ask}';

    protected $description = 'Moves calendar, chatbots, stock, credits and sites of every person into their one account.';

    public function handle(AccountMerge $merge): int
    {
        $really = (bool) $this->option('really');
        $undo = (bool) $this->option('undo');
        if ($undo && ! $really) {
            $this->error('Undoing changes data. Add --really when you mean it.');

            return self::FAILURE;
        }
        if ($really && ! $this->laravel->isDownForMaintenance()) {
            // Somebody who books or sells in the same second could still write to the old place.
            $this->error('Put the site in maintenance first (php artisan down) and stop the queue workers.');

            return self::FAILURE;
        }
        if ($really && ! $this->option('force') && ! $this->confirm('Is there a fresh backup of the database, and shall it start?')) {
            return self::FAILURE;
        }
        $people = User::query()->whereIn('id', DB::connection(config('tenancy.database.central_connection'))->table('workspaces')->select('owner_id'));
        if ($only = $this->option('user')) {
            $people->where(fn ($q) => $q->whereIn('id', array_filter($only, 'is_numeric'))->orWhereIn('email', $only));
        }
        $failed = $done = 0;
        foreach ($people->orderBy('id')->lazyById() as $user) {
            try {
                if ($undo) {
                    $many = $merge->undo($user);
                    $done += $many > 0 ? 1 : 0;
                    $many > 0 && $this->line('Person '.$user->id.': '.$many.' taken apart again.');

                    continue;
                }
                $result = $merge->run($user, $really);
                if ($result['merged'] === 0) {
                    continue;
                }
                $done++;
                $this->line('Person '.$user->id.': '.$result['merged'].' joined, all counts and credits the same before and after.');
                foreach ($result['notes'] as $note) {
                    $this->line('  - '.$note);
                }
            } catch (Throwable $e) {
                // One person at a time: the others go on, and this one stays exactly as it was.
                $failed++;
                report($e);
                $this->error('Person '.$user->id.' was left as it was: '.$e->getMessage());
            }
        }
        $this->info(($really ? '' : 'Trial only, nothing was changed. ').$done.' '.($done === 1 ? 'person' : 'people').', '.$failed.' not possible.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
