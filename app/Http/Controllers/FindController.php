<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Tenant;
use App\Services\Calendar\CalendarAccess;
use App\Services\HotelBookingService;
use App\Services\ToolSwitches;
use App\Support\Money;
use App\Support\TenantScope;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Tanent\Services\TenantServiceInterface;
use Throwable;

/**
 * "Find anything": the person's own records whose name, number or email has the typed words. Screens and jobs are
 * found in the browser; this looks only in what the person may open, and only in tools that are switched on.
 */
final class FindController extends Controller
{
    private const EACH = 5;

    public function __construct(private readonly ToolSwitches $tools, private readonly TenantServiceInterface $tenants, private readonly CalendarAccess $calendars) {}

    public function __invoke(Request $request): JsonResponse
    {
        $words = mb_strtolower(trim(mb_substr((string) $request->query('q', ''), 0, 60)));
        if (mb_strlen($words) < 2) {
            return $this->answer([]);
        }
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $words).'%'; // read with "escape '!'"
        $sites = $this->tenants->listOwned($request->user());
        $site = $this->site($request, $sites);
        $managed = $this->ask(fn () => $this->calendars->workspaces($request->user())
            ->filter(fn (object $w): bool => ! $request->user()->isSuperAdmin() || (int) $w->owner_id === (int) $request->user()->id)
            ->filter(fn (object $w): bool => $this->calendars->canManage($request->user(), $w))->pluck('id')->all());

        return $this->answer(array_merge(
            $this->named($sites, $words),
            $site ? $this->ask(fn () => TenantScope::run($site, fn () => $this->inSite($site, $like))) : [],
            $this->tools->on('inventory') ? $this->ask(fn () => $this->stock($managed, $like)) : [],
            $this->tools->on('calendar') ? $this->ask(fn () => $this->meetings($request->user()->id, $managed, $like)) : [],
        ));
    }

    /** The site in the menu: one the person can open, never one from another account. */
    private function site(Request $request, Collection $sites): ?Tenant
    {
        $id = (string) $request->query('site', '');

        return $id !== '' && $sites->where('status', 'active')->contains('id', $id) ? Tenant::query()->find($id) : null;
    }

    /** The person's sites with these words in their name or address. They open where "Open" on Home leads. */
    private function named(Collection $sites, string $words): array
    {
        return $sites->filter(fn (Tenant $s): bool => str_contains(mb_strtolower($s->store_name.' '.$s->platform_host), $words))->take(self::EACH)
            ->map(fn (Tenant $s): array => ['kind' => 'Site', 'title' => (string) $s->store_name, 'about' => (string) $s->platform_host, 'url' => $this->tools->siteHome($s)])->values()->all();
    }

    /** @return list<array{kind: string, title: string, about: string, url: string}> */
    private function inSite(Tenant $site, string $like): array
    {
        $db = DB::connection('tenant');
        $found = [];
        if ($site->site_type === 'ecommerce') {
            if ($this->tools->on('orders')) {
                foreach ($db->table('orders')->where(fn ($q) => $q->whereRaw("lower(order_number) like ? escape '!'", [$like])->orWhereRaw("lower(shipping_name) like ? escape '!'", [$like]))
                    ->orderByDesc('id')->limit(self::EACH)->get(['id', 'order_number', 'shipping_name', 'total_minor', 'currency']) as $o) {
                    $found[] = ['kind' => 'Order', 'title' => $o->order_number, 'about' => trim($o->shipping_name.' · '.Money::format($o->total_minor, $o->currency), ' ·'), 'url' => route('admin.orders.show', [$site->id, $o->id])];
                }
            }
            if ($this->tools->on('products')) {
                foreach ($db->table('site_products')->whereRaw("lower(name) like ? escape '!'", [$like])->orderBy('name')->limit(self::EACH)->get(['id', 'name', 'status', 'stock_quantity']) as $p) {
                    $found[] = ['kind' => 'Product', 'title' => $p->name, 'about' => $p->status === 'draft' ? 'Draft' : $p->stock_quantity.' in stock', 'url' => route('sites.products.edit', [$site->id, $p->id])];
                }
            }
        } elseif (! HotelBookingService::isHotelSite($site) && $this->tools->on('projects')) {
            foreach ($db->table('site_projects')->whereRaw("lower(title) like ? escape '!'", [$like])->orderBy('title')->limit(self::EACH)->get(['id', 'title', 'status']) as $p) {
                $found[] = ['kind' => 'Project', 'title' => $p->title, 'about' => ucfirst((string) $p->status), 'url' => route('sites.projects.edit', [$site->id, $p->id])];
            }
        }
        if ($this->tools->on('leads')) {
            foreach ($db->table('site_leads')->where(fn ($q) => $q->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(email) like ? escape '!'", [$like]))->orderByDesc('id')->limit(self::EACH)->get(['id', 'name', 'email', 'created_at']) as $l) {
                $found[] = ['kind' => 'Lead', 'title' => (string) ($l->name ?: $l->email), 'about' => 'Wrote on '.Carbon::parse($l->created_at)->format('j M'), 'url' => route('sites.leads.show', [$site->id, $l->id])];
            }
        }

        return $found;
    }

    private function stock(array $workspaces, string $like): array
    {
        return $this->db()->table('inv_items')->whereIn('workspace_id', $workspaces)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(sku) like ? escape '!'", [$like]))->orderBy('name')->limit(self::EACH)->get(['id', 'name', 'sku', 'on_hand', 'is_bundle'])
            ->map(fn (object $i): array => ['kind' => 'Stock', 'title' => $i->name, 'about' => $i->sku.' · '.($i->is_bundle ? 'bundle' : $i->on_hand.' on hand'), 'url' => route('inventory.items.show', $i->id)])->all();
    }

    private function meetings(int $userId, array $managed, string $like): array
    {
        return $this->db()->table('cal_booking_attendees as a')->join('cal_bookings as b', 'b.id', '=', 'a.booking_id')
            ->where(fn ($q) => $q->whereIn('b.workspace_id', $managed)->orWhere('b.host_id', $userId))
            ->where(fn ($q) => $q->whereRaw("lower(a.name) like ? escape '!'", [$like])->orWhereRaw("lower(a.email) like ? escape '!'", [$like]))
            ->orderByDesc('b.starts_at')->limit(self::EACH)->get(['b.id', 'a.name', 'b.starts_at', 'b.status'])
            ->map(fn (object $b): array => ['kind' => 'Booking', 'title' => $b->name, 'about' => Carbon::parse($b->starts_at)->format('j M Y').' · '.str_replace('_', ' ', (string) $b->status), 'url' => route('calendar.bookings.show', $b->id)])->all();
    }

    private function answer(array $found): JsonResponse
    {
        return response()->json(['found' => $found])->header('Cache-Control', 'private, no-store');
    }

    /** One place that cannot be read leaves out its own lines. */
    private function ask(Closure $read): array
    {
        try {
            return $read();
        } catch (Throwable $failure) {
            Log::debug('Find: one place could not be read', ['exception_type' => $failure::class]);

            return [];
        }
    }

    private function db(): \Illuminate\Database\Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }
}
