<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\Tenant\SitePost;
use App\Models\User;
use App\Support\Clock;
use App\Support\TenantScope;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use App\Support\Like;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The blog of a site, for its owner. */
final class SitePosts
{
    public const PER_PAGE = 10;

    /** @param string $state live, waiting, draft or '' for all */
    public function list(User $actor, Tenant $site, string $search = '', string $state = ''): LengthAwarePaginator
    {
        return $this->in($actor, $site, static fn (): LengthAwarePaginator => SitePost::query()
            ->when($search !== '', static fn ($q) => $q->whereRaw("lower(title) like ? escape '!'", [Like::has(mb_strtolower($search))]))
            ->when($state !== '', static fn ($q) => match ($state) {
                'live' => $q->where('status', 'published')->where('published_at', '<=', now()),
                'waiting' => $q->where('status', 'published')->where('published_at', '>', now()),
                default => $q->where('status', '!=', 'published'),
            })->orderByRaw('published_at desc nulls first')->orderByDesc('id')->paginate(self::PER_PAGE)->withQueryString());
    }

    public function find(User $actor, Tenant $site, int $id): SitePost
    {
        return $this->in($actor, $site, static fn (): SitePost => SitePost::query()->findOrFail($id));
    }

    /** @param array<string, mixed> $data validated fields of the form; 'when' is a local time of the site */
    public function save(User $actor, Tenant $site, ?int $id, array $data): SitePost
    {
        $when = ($data['when'] ?? null) ? Carbon::parse($data['when'], Clock::of($site))->utc() : null;

        return $this->in($actor, $site, function () use ($id, $data, $when): SitePost {
            $post = $id === null ? new SitePost : SitePost::query()->findOrFail($id);
            if ($id === null && ($no = $this->refusal((string) $data['title'])) !== null) {
                throw ValidationException::withMessages(['title' => $no]);
            }
            $post->slug ??= Str::slug((string) $data['title']);
            $post->fill(['title' => $data['title'], 'summary' => (string) ($data['summary'] ?? ''), 'body' => $data['body'], 'author' => (string) ($data['author'] ?? ''), 'status' => $data['status']]);
            $post->image_path = $data['image_path'] ?? $post->image_path;
            // Without a day it is out now, and keeps the day it came out when it is changed later.
            $post->published_at = $data['status'] === 'published' ? ($when ?? ($post->published_at?->isPast() ? $post->published_at : now())) : $when;
            $post->save();

            return $post;
        });
    }

    /** A post's web address comes from its title, so two can't have the same. Runs inside the site. */
    public function refusal(string $title): ?string
    {
        $slug = Str::slug($title);

        return $slug === '' || strlen($slug) > 100 || SitePost::query()->where('slug', $slug)->exists()
            ? 'You already have a post with this title, or the title has no letters or numbers. Choose a different title.' : null;
    }

    public function delete(User $actor, Tenant $site, int $id): string
    {
        return $this->in($actor, $site, static function () use ($site, $id): string {
            $post = SitePost::query()->findOrFail($id);
            $post->delete();
            if (str_starts_with((string) $post->image_path, 'sites/'.$site->id.'/posts/')) {
                Storage::disk('public')->delete($post->image_path);
            }

            return (string) $post->title;
        });
    }

    private function in(User $actor, Tenant $site, callable $do): mixed
    {
        Gate::forUser($actor)->authorize('manage', $site);

        return TenantScope::run($site, $do);
    }
}
