<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Models\User;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A person's saved sets of hours in a workspace ("Working hours", "Evenings", "Saturday clinic"). One is the
 * default; the others are used where they are chosen: a meeting type, a booking page or a chatbot.
 */
final class Schedules
{
    public const MAX = 20;

    public const MAX_RANGES = 6;

    public const MAX_DATES = 100;

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** The person's own hours, the default first. */
    public function mine(User $user, object $workspace): Collection
    {
        return Schedule::query()->where(['workspace_id' => $workspace->id, 'user_id' => $user->id])->orderByDesc('is_default')->orderBy('name')->orderBy('id')->get();
    }

    public function find(User $user, object $workspace, int $id): Schedule
    {
        return Schedule::query()->where(['workspace_id' => $workspace->id, 'user_id' => $user->id])->findOrFail($id);
    }

    /** New hours start as a copy of another set, or Monday to Friday 09:00–17:00. The first set is the default. */
    public function create(User $user, object $workspace, string $name, ?int $copyOf = null): Schedule
    {
        return $this->db()->transaction(function () use ($user, $workspace, $name, $copyOf) {
            $this->lock($workspace);
            $mine = $this->mine($user, $workspace);
            if ($mine->count() >= self::MAX) {
                throw ValidationException::withMessages(['name' => 'You can keep up to '.self::MAX.' sets of hours. Delete one you no longer use.']);
            }
            $source = $copyOf ? $this->find($user, $workspace, $copyOf) : null;

            return Schedule::create([
                'workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => $this->name($mine, $name),
                'timezone' => $source->timezone ?? $mine->first()->timezone ?? 'Asia/Kolkata',
                'weekly' => $source ? $source->weekly : Schedule::defaultWeekly(), 'overrides' => $source ? $source->overrides : [],
                'is_default' => $mine->isEmpty(),
            ]);
        });
    }

    public function rename(User $user, object $workspace, Schedule $schedule, string $name): void
    {
        $schedule->update(['name' => $this->name($this->mine($user, $workspace)->where('id', '!=', $schedule->id), $name)]);
    }

    /** Two sets with one name could not be told apart where they are chosen. */
    private function name(Collection $others, string $name): string
    {
        $name = trim($name);
        if ($others->contains(fn (Schedule $s) => mb_strtolower($s->name) === mb_strtolower($name))) {
            throw ValidationException::withMessages(['name' => 'You already have hours called "'.$name.'". Choose another name.']);
        }

        return $name;
    }

    public function makeDefault(User $user, object $workspace, int $id): Schedule
    {
        return $this->db()->transaction(function () use ($user, $workspace, $id) {
            $this->lock($workspace);
            $schedule = $this->find($user, $workspace, $id);
            Schedule::query()->where(['workspace_id' => $workspace->id, 'user_id' => $user->id])->whereKeyNot($id)->update(['is_default' => false]);
            $schedule->update(['is_default' => true]);

            return $schedule;
        });
    }

    /** Hours in use are never deleted silently: that would change when people can book. */
    public function delete(User $user, object $workspace, int $id): void
    {
        $this->db()->transaction(function () use ($user, $workspace, $id) {
            $this->lock($workspace);
            $schedule = $this->find($user, $workspace, $id);
            if ($schedule->is_default) {
                throw ValidationException::withMessages(['schedule' => 'These are your default hours. Make another set the default first.']);
            }
            if ($uses = $this->uses($schedule)) {
                throw ValidationException::withMessages(['schedule' => '"'.$schedule->name.'" is still used by '.implode(', ', $uses).'. Choose other hours there first.']);
            }
            $schedule->delete();
        });
    }

    /** Where a set of hours is chosen. @return list<string> */
    public function uses(Schedule $schedule): array
    {
        return [
            ...EventType::query()->where('schedule_id', $schedule->id)->orderBy('title')->pluck('title')->map(fn ($t) => 'the meeting type "'.$t.'"'),
            ...BookingPage::query()->where('schedule_id', $schedule->id)->orderBy('title')->pluck('title')->map(fn ($t) => 'the booking page "'.$t.'"'),
            ...$this->db()->table('ai_deployments')->where('schedule_id', $schedule->id)->orderBy('name')->pluck('name')->map(fn ($t) => 'the chatbot on "'.$t.'"'),
        ];
    }

    // ---- Special dates ------------------------------------------------------------------------

    /** One date with its own hours, or closed. It replaces that day's weekly hours. */
    public function saveDate(User $user, object $workspace, int $id, string $date, bool $closed, array $ranges): void
    {
        $value = $closed ? ['closed' => true] : ['ranges' => self::ranges($ranges, $date)];
        $this->db()->transaction(function () use ($user, $workspace, $id, $date, $value) {
            $this->lock($workspace);
            $schedule = $this->find($user, $workspace, $id);
            // Dates that have passed are dropped, so the list never fills up with old ones.
            $today = Clock::localDate(now()->getTimestamp(), $schedule->timezone);
            $dates = array_filter($schedule->overrides ?: [], fn ($d) => $d >= $today, ARRAY_FILTER_USE_KEY);
            $dates[$date] = $value;
            if (count($dates) > self::MAX_DATES) {
                throw ValidationException::withMessages(['date' => 'A set of hours can have up to '.self::MAX_DATES.' special dates.']);
            }
            ksort($dates);
            $schedule->update(['overrides' => $dates]);
        });
    }

    public function removeDate(User $user, object $workspace, int $id, string $date): void
    {
        $this->db()->transaction(function () use ($user, $workspace, $id, $date) {
            $this->lock($workspace);
            $schedule = $this->find($user, $workspace, $id);
            $dates = $schedule->overrides ?: [];
            unset($dates[$date]);
            $schedule->update(['overrides' => $dates]);
        });
    }

    /**
     * Typed time ranges, checked and in order. Empty rows are skipped.
     *
     * @return list<array{start:string, end:string}>
     */
    public static function ranges(array $rows, string $day, string $field = 'days'): array
    {
        $out = [];
        foreach (array_slice($rows, 0, self::MAX_RANGES) as $r) {
            $start = is_string($r['start'] ?? null) ? $r['start'] : '';
            $end = is_string($r['end'] ?? null) ? $r['end'] : '';
            if ($start === '' && $end === '') {
                continue;
            }
            if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || ! preg_match('/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/', $end) || $start >= $end) {
                throw ValidationException::withMessages([$field => ucfirst($day).': each range needs a start before its end, such as 09:00 to 13:00.']);
            }
            $out[] = ['start' => $start, 'end' => $end];
        }
        usort($out, fn ($a, $b) => strcmp($a['start'], $b['start']));
        for ($i = 1; $i < count($out); $i++) {
            if ($out[$i]['start'] < $out[$i - 1]['end']) {
                throw ValidationException::withMessages([$field => ucfirst($day).': the time ranges overlap.']);
            }
        }
        if (! $out) {
            throw ValidationException::withMessages([$field => ucfirst($day).' is open but has no hours. Add hours or close the day.']);
        }

        return $out;
    }

    /** One change at a time per workspace: default, limit and special dates are read, then written. */
    private function lock(object $workspace): void
    {
        $this->db()->table('workspaces')->where('id', $workspace->id)->lockForUpdate()->first();
    }
}
