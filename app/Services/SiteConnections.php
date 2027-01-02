<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\OwnAddress;
use App\Support\SiteMembers;
use Illuminate\Database\Connection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * What a site shows from the rest of the platform: booking pages (a "Book a time" button and the Booking
 * section) and a chatbot. Every site has its own workspace, so a connection may cross workspaces; the person
 * making it must manage both sides. Booking itself always happens on the platform's own booking page.
 */
final class SiteConnections
{
    public const DEFAULT_LABEL = 'Book a time';

    public const SIDES = ['left' => 'Bottom left', 'right' => 'Bottom right'];

    /** Remembers which site a visitor came from, so the booking page can lead back to it. */
    public const SESSION_KEY = 'booking_from_site';

    public function __construct(private readonly CalendarAccess $access, private readonly ToolSwitches $tools) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    // ---- Who may connect what -----------------------------------------------------------------

    /** Live sites this person manages (as its owner or admin). */
    public function sites(User $user): Collection
    {
        return Tenant::query()->whereIn('id', SiteMembers::siteIds((int) $user->getKey(), SiteMembers::MANAGERS))->where('status', 'active')->orderBy('store_name')->get()
            ->filter(fn (Tenant $site) => $user->can('manage', $site))->values();
    }

    /** Booking pages this person manages, with the name of whose they are when it is somebody else. */
    public function pages(User $user): Collection
    {
        $workspaces = collect($this->access->workspaces($user))->filter(fn ($w) => $this->access->canManage($user, $w))->keyBy('id');

        return BookingPage::query()->whereIn('workspace_id', $workspaces->keys())->orderBy('title')->get()
            ->each(fn (BookingPage $p) => $p->setAttribute('workspace_name', (int) $workspaces[$p->workspace_id]->owner_id === (int) $user->getKey() ? '' : $workspaces[$p->workspace_id]->name));
    }

    // ---- Booking pages on a site --------------------------------------------------------------

    /** Connections of these booking pages, by page id. @return Collection<int, Collection> */
    public function sitesOfPages(iterable $pageIds): Collection
    {
        return $this->db()->table('cal_booking_page_sites as l')->join('tenants as t', 't.id', '=', 'l.tenant_id')
            ->whereIn('l.booking_page_id', collect($pageIds))->orderBy('t.store_name')
            ->get(['l.booking_page_id', 'l.show_button', 't.id', 't.store_name', 't.platform_host'])->groupBy('booking_page_id');
    }

    /** Everything connected to one site, in order, for its settings screen. */
    public function linksOf(Tenant $site): Collection
    {
        return $this->db()->table('cal_booking_page_sites')->where('tenant_id', $site->getKey())->orderBy('position')->orderBy('booking_page_id')->get();
    }

    /**
     * Saves which booking pages a site shows. Only pages this person manages can be added or removed; a page
     * someone else connected stays unless it is one of theirs too.
     *
     * @param  list<int>  $pageIds
     */
    public function saveForSite(User $user, Tenant $site, array $pageIds, ?int $buttonPage, string $label, string $side): void
    {
        $mine = $this->pages($user)->pluck('id')->map(fn ($id) => (int) $id);
        $current = $this->linksOf($site)->pluck('booking_page_id')->map(fn ($id) => (int) $id);
        $ids = collect($pageIds)->map(fn ($id) => (int) $id)->unique()->values();
        if ($ids->diff($mine)->diff($current)->isNotEmpty()) {
            throw ValidationException::withMessages(['pages' => 'Choose booking pages you manage.']);
        }
        if ($buttonPage !== null && ! $ids->contains($buttonPage)) {
            throw ValidationException::withMessages(['button_page' => 'Tick the booking page the button opens as well.']);
        }
        $label = trim($label) ?: self::DEFAULT_LABEL;
        $this->db()->transaction(function () use ($user, $site, $ids, $buttonPage, $label, $side) {
            $this->db()->table('tenants')->where('id', $site->getKey())->lockForUpdate()->first();
            // Removing is always allowed: the site's managers decide what their site shows.
            $this->db()->table('cal_booking_page_sites')->where('tenant_id', $site->getKey())->whereNotIn('booking_page_id', $ids)->delete();
            foreach ($ids as $position => $id) {
                $this->put($user, $site, $id, ['position' => $position, 'show_button' => $id === $buttonPage, 'button_label' => $label, 'button_side' => $side]);
            }
        });
    }

    /**
     * Saves which of this person's sites show a booking page (the list on the booking page's own form). A newly
     * connected site gets the "Book a time" button unless another page already has it there.
     *
     * @param  list<string>  $siteIds
     */
    public function saveForPage(User $user, BookingPage $page, array $siteIds): void
    {
        $mine = $this->sites($user)->keyBy(fn (Tenant $t) => (string) $t->getKey());
        $wanted = collect($siteIds)->map(fn ($id) => (string) $id)->unique();
        if ($wanted->diff($mine->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['sites' => 'Choose sites you manage.']);
        }
        $this->db()->transaction(function () use ($user, $page, $mine, $wanted) {
            $this->db()->table('cal_booking_page_sites')->where('booking_page_id', $page->id)
                ->whereIn('tenant_id', $mine->keys()->diff($wanted))->delete();
            foreach ($wanted as $siteId) {
                $this->db()->table('tenants')->where('id', $siteId)->lockForUpdate()->first();
                $links = $this->linksOf($mine[$siteId]);
                if ($links->contains('booking_page_id', $page->id)) {
                    continue;
                }
                $this->put($user, $mine[$siteId], (int) $page->id, [
                    'position' => $links->count(), 'show_button' => ! $links->contains('show_button', true),
                    'button_label' => self::DEFAULT_LABEL, 'button_side' => 'left',
                ]);
            }
        });
    }

    /** For a site that is still being set up: it shows these as soon as it opens. */
    public function prepare(User $user, Tenant $site, ?BookingPage $page, ?string $chatbot): void
    {
        if ($page) {
            $this->put($user, $site, (int) $page->id, ['position' => 0, 'show_button' => true, 'button_label' => self::DEFAULT_LABEL, 'button_side' => 'left']);
        }
        if ($chatbot !== null) {
            $this->db()->table('ai_deployments')->where(['id' => $chatbot, 'workspace_id' => $site->workspace_id])->whereNull('tenant_id')
                ->update(['tenant_id' => $site->getKey(), 'origin' => Ai\WidgetDeployments::siteOrigin($site), 'verified_at' => now(), 'updated_at' => now()]);
        }
    }

    private function put(User $user, Tenant $site, int $pageId, array $values): void
    {
        $key = ['tenant_id' => $site->getKey(), 'booking_page_id' => $pageId];
        $table = $this->db()->table('cal_booking_page_sites');
        if ((clone $table)->where($key)->exists()) {
            $table->where($key)->update($values + ['updated_at' => now()]);
        } else {
            $table->insert($key + $values + ['created_by' => $user->getKey(), 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    // ---- The chatbot of a site ----------------------------------------------------------------

    /** The chatbot chosen for a site, for its settings screen; "live" = visitors see it. */
    public function chatOf(Tenant $site): ?object
    {
        $chat = $this->db()->table('ai_deployments as d')->join('ai_assistants as a', 'a.id', '=', 'd.assistant_id')->where('d.tenant_id', $site->getKey())
            ->first(['d.id', 'd.name', 'd.assistant_id', 'd.position', 'd.enabled', 'd.verified_at', 'a.name as assistant', 'a.active', 'a.suspended', 'a.active_release_id']);
        if ($chat) {
            $chat->live = $chat->enabled && $chat->verified_at && $chat->active && ! $chat->suspended && $chat->active_release_id;
        }

        return $chat;
    }

    /** Assistants of every workspace this person manages. */
    public function assistants(User $user): Collection
    {
        $workspaces = collect($this->access->workspaces($user))->filter(fn ($w) => $this->access->canManage($user, $w))->pluck('id');

        return $this->db()->table('ai_assistants')->whereIn('workspace_id', $workspaces)->orderBy('name')->get(['id', 'name']);
    }

    // ---- On the public site -------------------------------------------------------------------

    /** The platform's own address: site pages run on another host, so relative links would stay on the site. */
    public static function platformUrl(string $path): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    public static function bookingUrl(Tenant $site, BookingPage $page, ?EventType $type = null): string
    {
        $path = route('book.'.($type ? 'event' : 'page'), array_filter(['page' => $page->slug, 'type' => $type?->slug, 'site' => $site->slug]), false);

        return $page->main_domain ? 'https://'.$page->main_domain.$path : self::platformUrl($path);
    }

    /** The booking page inside a frame: the same free times, without the page around them. */
    public static function frameUrl(Tenant $site, BookingPage $page): string
    {
        $types = $page->eventTypes;

        return self::platformUrl(route($types->count() === 1 ? 'book.event' : 'book.page', array_filter(['page' => $page->slug, 'type' => $types->count() === 1 ? $types->first()->slug : null, 'embed' => 1, 'site' => $site->slug]), false));
    }

    /**
     * Booking pages a Booking section of this site can show, for the editor: those connected to it, and all of the
     * person's own when the site is theirs too.
     *
     * @return list<array{id: int, title: string, active: bool}>
     */
    public function sectionPages(User $user, Tenant $site): array
    {
        $own = (int) $site->owner_id === (int) $user->getKey();

        return BookingPage::query()->where(fn ($q) => $q->whereIn('id', $this->linksOf($site)->pluck('booking_page_id'))->when($own, fn ($q) => $q->orWhereIn('workspace_id', $this->ownedBy($site))))
            ->orderBy('title')->get(['id', 'title', 'is_active'])->map(fn (BookingPage $p): array => ['id' => (int) $p->id, 'title' => $p->title, 'active' => $p->is_active])->all();
    }

    /** Everything the owner of a site owns. */
    private function ownedBy(Tenant $site): \Illuminate\Database\Query\Builder
    {
        return $this->db()->table('workspaces')->where('owner_id', $site->owner_id)->select('id');
    }

    /**
     * Live booking pages of a site with the meeting types visitors may see. One chosen for a section needs no
     * connection when it belongs to the owner of the site.
     */
    public function publicPages(Tenant $site, ?int $only = null): Collection
    {
        if (! $this->tools->on('connections') || ! $this->tools->on('calendar')) {
            return collect();
        }
        $ids = $this->linksOf($site)->pluck('booking_page_id');
        if ($only !== null) {
            $ids = collect($ids->contains($only) || BookingPage::query()->whereKey($only)->whereIn('workspace_id', $this->ownedBy($site))->exists() ? [$only] : []);
        }
        if ($ids->isEmpty()) {
            return collect();
        }
        $pages = BookingPage::query()->whereIn('id', $ids)->where('is_active', true)->with([
            'schedule', 'eventTypes' => fn ($q) => $q->where('is_active', true)->where('is_hidden', false),
        ])->get()->keyBy('id');

        return $ids->map(fn ($id) => $pages[$id] ?? null)->filter()->values();
    }

    /**
     * The floating button and the chatbot of a site. A site must open even when this cannot be read, so a
     * failure is reported and nothing is shown.
     *
     * @return array{button: ?array{url:string, label:string, side:string}, chat: ?array{id:string, side:string, src:string}}
     */
    public function widgets(Tenant $site): array
    {
        if (! $this->tools->on('connections')) {
            return ['button' => null, 'chat' => null];
        }
        try {
            $link = ! $this->tools->on('calendar') ? null : $this->db()->table('cal_booking_page_sites as l')->join('cal_booking_pages as p', 'p.id', '=', 'l.booking_page_id')
                ->where('l.tenant_id', $site->getKey())->where('l.show_button', true)->where('p.is_active', true)->first(['p.slug', 'p.main_domain', 'l.button_label', 'l.button_side']);
            $chat = $this->liveChat('d.tenant_id', (string) $site->getKey());
        } catch (Throwable $e) {
            report($e);

            return ['button' => null, 'chat' => null];
        }

        return [
            'button' => $link ? ['url' => self::bookingUrl($site, (new BookingPage)->forceFill(['slug' => $link->slug, 'main_domain' => $link->main_domain])),
                'label' => $link->button_label, 'side' => $link->button_side] : null,
            'chat' => $chat ? ['id' => $chat->id, 'side' => $chat->position, 'src' => self::platformUrl('/widget/v1.js')] : null,
        ];
    }

    /** A chatbot that answers visitors now, found by its site or its own id. */
    private function liveChat(string $column, string $value): ?object
    {
        if (! config('ai_widget.enabled') || ! $this->tools->on('ai.chatbot')) {
            return null;
        }

        return $this->db()->table('ai_deployments as d')->join('ai_assistants as a', 'a.id', '=', 'd.assistant_id')
            ->where($column, $value)->where('d.enabled', true)->whereNotNull('d.verified_at')
            ->where('a.active', true)->where('a.suspended', false)->whereNotNull('a.active_release_id')
            ->when(! $this->tools->on('inbox'), fn ($q) => $q->where('d.ai_replies', true))->first(['d.id', 'd.position']);
    }

    /**
     * The chatbot of a booking page: its own, or the one of the site the visitor came from, so they can still ask
     * something while they book. Booking must work even when this cannot be read.
     *
     * @return ?array{id: string, side: string, src: string}
     */
    public function pageChat(BookingPage $page, ?array $fromSite): ?array
    {
        if (! $this->tools->on('connections')) {
            return null;
        }
        try {
            $chat = $page->chat_deployment_id ? $this->liveChat('d.id', $page->chat_deployment_id) : null;
            $chat ??= ! empty($fromSite['site_id']) ? $this->liveChat('d.tenant_id', (string) $fromSite['site_id']) : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return $chat ? ['id' => $chat->id, 'side' => $chat->position, 'src' => OwnAddress::isPlatform(request()->getHost()) ? url('/widget/v1.js') : self::platformUrl('/widget/v1.js')] : null;
    }

    // ---- Back from the booking page -----------------------------------------------------------

    /** Notes the site a visitor came from. Only a site that shows this booking page counts, or one of the same owner: its pages can show it in a Booking section. */
    public function remember(Request $r, BookingPage $page): void
    {
        $slug = $r->query('site');
        if (! is_string($slug) || $slug === '' || strlen($slug) > 63) {
            return;
        }
        $site = Tenant::query()->where(['slug' => $slug, 'status' => 'active'])
            ->where(fn ($q) => $q->whereIn('id', $this->db()->table('cal_booking_page_sites')->where('booking_page_id', $page->id)->select('tenant_id'))
                ->orWhereIn('owner_id', $this->db()->table('workspaces')->where('id', $page->workspace_id)->select('owner_id')))->first();
        if ($site) {
            $r->session()->put(self::SESSION_KEY, ['page_id' => (int) $page->id, 'site_id' => (string) $site->getKey(), 'name' => $site->store_name, 'url' => $site->publicUrl()]);
        }
    }

    /** @return array{name:string, url:string, site_id?:string}|null the site to lead back to, for this booking page only */
    public static function back(?array $from, ?int $pageId): ?array
    {
        return $from && $pageId !== null && ($from['page_id'] ?? null) === $pageId ? $from : null;
    }
}
