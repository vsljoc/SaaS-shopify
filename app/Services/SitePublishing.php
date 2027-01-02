<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Notifications\SiteNews;
use App\Support\Clock;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Publishing a site's saved changes at a moment its owner chose. */
final class SitePublishing
{
    public function __construct(private readonly SitePageService $pages, private readonly AuditLog $log) {}

    public function plan(User $actor, Tenant $site, ?string $when): ?Carbon
    {
        Gate::forUser($actor)->authorize('manage', $site);
        $at = $when === null ? null : Carbon::parse($when, Clock::of($site))->utc();
        if ($at !== null && ($at->isPast() || $at > now()->addYear())) {
            throw ValidationException::withMessages(['publish_at' => 'Choose a time in the future, within a year.']);
        }
        $site->update(['publish_at' => $at, 'publish_by' => $at ? $actor->getKey() : null]);

        return $at;
    }

    /** @return int how many sites were published */
    public function due(): int
    {
        $done = 0;
        foreach (Tenant::query()->where('status', 'active')->whereNotNull('publish_at')->where('publish_at', '<=', now())->limit(50)->get() as $site) {
            // Taken before the work, so two runs at once never publish twice.
            if (Tenant::query()->whereKey($site->id)->where('publish_at', $site->getRawOriginal('publish_at'))->update(['publish_at' => null, 'publish_by' => null]) !== 1) {
                continue;
            }
            $person = User::query()->find($site->publish_by);
            try {
                $this->pages->publish($person ?? throw ValidationException::withMessages(['by' => 'The person who planned this has no account any more.']), $site->refresh());
                $this->log->add('site.published', 'Published '.$site->store_name.' at the planned time', $site, $person);
                \App\Services\Push\Alerts::site($site, 'sites', $site->store_name.' is published', 'Your changes went live at the time you planned.', \App\Services\Push\Alerts::path('sites.index'), 'publish-'.$site->getKey());
                $done++;
            } catch (Throwable $failure) {
                $failure instanceof ValidationException ?: report($failure);
                $why = $failure instanceof ValidationException ? collect($failure->errors())->flatten()->first() : 'Something went wrong on our side.';
                \App\Services\Push\Alerts::site($site, 'sites', $site->store_name.' was not published', (string) $why, \App\Services\Push\Alerts::path('sites.index'), 'publish-'.$site->getKey());
                rescue(fn () => ($person ?? User::query()->find($site->owner_id))?->notify(new SiteNews($site->store_name.' was not published', ['You planned to publish your changes now, and it did not work.', 'Why: '.$why, 'Open the editor and press Publish to do it yourself.'])));
            }
        }

        return $done;
    }
}
