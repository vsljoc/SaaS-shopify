<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Platform\ToolCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Calendar\Video\LiveKit;
use App\Services\Calendar\Video\VideoMeetings;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Which tools of the platform are on (Platform → Sidebar & tools). Only what was switched off is stored, so a new
 * tool starts on; a tool marked starts_off in the catalogue starts off, and is stored once it is switched on.
 * Switching a tool off hides and blocks it; nothing of a customer is changed or deleted.
 */
final class ToolSwitches
{
    public const SETTING = 'tools';

    /** @var list<string>|null read once per request or job */
    private ?array $off = null;

    public function __construct(private readonly PlatformSettingsRepository $settings) {}

    /** Can people use this now? Also looks at the tool it belongs to and the tools it needs. */
    public function on(string $key): bool
    {
        $tool = ToolCatalog::find($key) ?? throw new InvalidArgumentException('Unknown tool '.$key);
        if (! $this->switchedOn($key) || (isset($tool['parent']) && ! $this->switchedOn($tool['parent']))) {
            return false;
        }

        // Options are looked at by their own switch: asking on() for them would come back here.
        return ! isset($tool['needs']) || array_filter($tool['needs'], fn (string $need): bool => (ToolCatalog::find($need)['parent'] ?? null) === $key
            ? $this->switchedOn($need) : $this->on($need)) !== [];
    }

    /** Its own switch, as shown on the settings screen. */
    public function switchedOn(string $key): bool
    {
        return ! in_array($key, $this->off(), true);
    }

    /** The tool that keeps this route from answering, or null. An option names itself only when its parent is on. */
    public function blocking(?string $route): ?string
    {
        if ($route === null || $this->off() === []) {
            return null;
        }
        foreach (ToolCatalog::all() as $key => $tool) {
            if (Str::is($tool['routes'] ?? [], $route) && ! Str::is($tool['except'] ?? [], $route) && ! $this->on($key)) {
                return isset($tool['parent']) && ! $this->on($tool['parent']) ? $tool['parent'] : $key;
            }
        }

        return null;
    }

    /** Plan features customers do not see while their tool is off, or cannot work: nobody should pay for them. */
    public function hidesFeature(string $feature): bool
    {
        if ($feature === VideoMeetings::FEATURE && ! app(LiveKit::class)->enabled()) {
            return true;
        }
        $tools = array_keys(array_filter(ToolCatalog::all(), static fn (array $tool): bool => in_array($feature, $tool['features'] ?? [], true)));

        return $tools !== [] && array_filter($tools, $this->on(...)) === [];
    }

    /** The first screen of a site that is on: the link from the sidebar, the site switcher and the editor. */
    public function siteHome(Tenant $site): string
    {
        if ($site->status !== 'active') {
            return route('sites.provisioning', $site->id);
        }
        $own = $site->site_type === 'ecommerce'
            ? ['orders' => 'admin.orders.index', 'products' => 'sites.products', 'categories' => 'sites.categories', 'collections' => 'sites.collections']
            : (HotelBookingService::isHotelSite($site) ? ['hotels' => 'sites.hotels.index'] : ['projects' => 'sites.projects']);
        foreach ($own + ['design' => 'sites.design', 'leads' => 'sites.leads', 'team' => 'sites.team', 'connections' => 'sites.connections.edit',
            'email' => 'sites.email.edit', 'payments' => 'admin.payment-settings', 'shipping' => 'admin.shipping-settings'] as $key => $route) {
            if ($this->on($key) && ($site->site_type === 'ecommerce' || ! in_array($key, ['payments', 'shipping'], true))) {
                return route($route, $site->id);
            }
        }

        return route('dashboard');
    }

    /**
     * Saves the switches of the settings screen. Tools the screen did not show keep their switch, so a screen
     * opened before an update cannot switch off something new.
     *
     * @param  list<string>  $shown
     * @param  list<string>  $on
     * @return array{on: list<string>, off: list<string>} what changed
     */
    public function save(array $shown, array $on, int $actorId): array
    {
        $before = $this->off();
        $after = array_values(array_filter(ToolCatalog::keys(), static fn (string $key): bool => in_array($key, $shown, true)
            ? ! in_array($key, $on, true) : in_array($key, $before, true)));
        $startsOff = self::startsOff();
        $this->settings->write(self::SETTING, ['off' => array_values(array_diff($after, $startsOff)), 'on' => array_values(array_diff($startsOff, $after))], $actorId);
        $this->off = $after;

        return ['on' => array_values(array_diff($before, $after)), 'off' => array_values(array_diff($after, $before))];
    }

    /** @return list<string> tools that are off until the platform owner switches them on */
    private static function startsOff(): array
    {
        return array_keys(array_filter(ToolCatalog::all(), static fn (array $tool): bool => $tool['starts_off'] ?? false));
    }

    /** @return list<string> */
    private function off(): array
    {
        if ($this->off === null) {
            try {
                $saved = $this->settings->read(self::SETTING);
                $off = is_array($saved['off'] ?? null) ? $saved['off'] : [];
                $on = is_array($saved['on'] ?? null) ? $saved['on'] : [];
                $this->off = array_values(array_intersect(ToolCatalog::keys(), [...$off, ...array_diff(self::startsOff(), $on)]));
            } catch (Throwable $e) {
                // Sites must open even when the setting cannot be read: everything counts as on, unless it starts off.
                report($e);
                $this->off = self::startsOff();
            }
        }

        return $this->off;
    }
}
