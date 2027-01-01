<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;

/** What the nightly backup of the server wrote down about itself (deploy/hosterdaddy/backup.sh). */
final class BackupState
{
    /** @return array{good: bool, text: string, more: list<string>}|null null where backups are not set up, as on a developer's computer */
    public function read(): ?array
    {
        $last = $this->file('last.json');
        if ($last === null) {
            return app()->isProduction() ? ['good' => false, 'text' => 'No backup has run yet', 'more' => ['Switch on the nightly backup on your server. The deploy guide says how, in section 8.']] : null;
        }
        $at = Carbon::parse($last['at']);
        $late = $at->lt(now()->subHours(36));
        $good = ($last['ok'] ?? false) === true && ! $late;
        $more = [];
        if ($late) {
            $more[] = 'It should run every night. Look at the timer on your server.';
        }
        $more[] = match ($last['offsite'] ?? 'off') {
            'ok' => 'A locked copy is on your other server.',
            'failed' => 'The copy to your other server failed.',
            default => 'It is only on this server. If the server is lost, so is the backup.',
        };
        if (($check = $this->file('check.json')) !== null) {
            $more[] = ($check['ok'] ?? false) === true ? 'Restoring it was tried '.Carbon::parse($check['at'])->diffForHumans().' and worked.' : 'Restoring it was tried '.Carbon::parse($check['at'])->diffForHumans().' and FAILED.';
            $good = $good && ($check['ok'] ?? false) === true;
        }

        return ['good' => $good && ($last['offsite'] ?? 'off') !== 'failed', 'text' => ($last['ok'] ?? false) === true ? 'Last backup '.$at->diffForHumans() : 'The backup '.$at->diffForHumans().' failed', 'more' => $more];
    }

    private function file(string $name): ?array
    {
        $path = rtrim((string) config('platform.backup_notes'), '/').'/'.$name;
        $data = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

        return is_array($data) && is_string($data['at'] ?? null) && strtotime($data['at']) !== false ? $data : null;
    }
}
