<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\FeatureCatalog;
use App\Models\BillingAddon;
use App\Platform\FunnelPages;
use App\Platform\SalesPages;
use App\Platform\ToolCatalog;
use App\Services\Billing\WalletBilling;
use App\Support\Money;
use Illuminate\Support\Collection;
use Throwable;

/**
 * The platform's hand-written pages: home, About and one sales page for each tool that is on (App\Platform\SalesPages).
 * They show what is really on sale: switched-off tools, closed marketplaces and plans that are not for sale stay out.
 */
final class SalesSite
{
    private const KINDS = WalletBilling::KINDS;

    /** Lines on a plan card of the home page, where no single tool is the subject. */
    private const FOCUS = ['products.count', 'staff.seats', 'storage.media_bytes', 'inventory.marketplaces', 'inventory.orders', 'ai.assistants', 'ai.monthly_credits', 'calendar.event_types', 'calendar.payments', 'calendar.video'];

    /** @var ?array<string, array<string, mixed>> */
    private ?array $tools = null;

    private ?Collection $catalog = null;

    public function __construct(private readonly ToolSwitches $switches, private readonly WalletBilling $billing, private readonly Company $company) {}

    /** The sales pages people can open now. @return array<string, array<string, mixed>> address => page */
    public function tools(): array
    {
        return $this->tools ??= array_filter(SalesPages::tools(), fn (array $page): bool => ! isset($page['tool']) || $this->switches->on($page['tool']));
    }

    /** @return list<string> the addresses of all pages but the home page, for the sitemap */
    public function addresses(): array
    {
        return [FunnelPages::SALES, FunnelPages::SERVICES, FunnelPages::PRICING, ...array_keys($this->tools()), SalesPages::ABOUT, ...array_keys($this->company->pages())];
    }

    /** @return ?array{0: string, 1: array<string, mixed>} view and its data, or null when there is no such page */
    public function page(string $slug): ?array
    {
        if ($slug === SalesPages::ABOUT) {
            return ['sales.about', ['company' => $this->company()]];
        }
        if ($slug === FunnelPages::SALES) {
            return ['sales.all-in-one', $this->everything()];
        }
        if ($slug === FunnelPages::SERVICES) {
            return ['sales.services', $this->services()];
        }
        if ($slug === FunnelPages::PRICING) {
            return ['sales.pricing', $this->pricing()];
        }
        if ($legal = $this->company->page($slug)) {
            return ['sales.legal', ['page' => $legal]];
        }
        $page = $this->tools()[$slug] ?? null;
        if ($page === null) {
            return null;
        }
        $page['rows'] = array_values(array_filter($page['rows'], fn (array $row): bool => collect($row[4] ?? [])->every(fn (string $tool): bool => $this->switches->on($tool))));
        $markets = $this->marketplaces();
        $words = [':marketplaces' => count($markets) === 1 ? '1 marketplace' : count($markets).' marketplaces', ':marketplace_names' => $markets === [] ? '' : $this->sentence($markets).'.'];
        array_walk_recursive($page, static function (mixed &$text) use ($words): void {
            $text = is_string($text) ? trim(strtr($text, [':marketplace_names' => $words[':marketplace_names'], ':marketplaces' => $words[':marketplaces']])) : $text;
        });
        if ($markets === [] && $slug === 'inventory-management') {
            array_shift($page['facts']);
        }

        return ['sales.tool', ['page' => $page, 'plans' => $this->plans($page['categories'], $page['focus']), 'addons' => $this->addons($page['categories'], $page['focus'])]];
    }

    /** @return array<string, mixed> */
    public function home(): array
    {
        return ['tools' => $this->tools(), 'plans' => $this->plans(array_keys(self::KINDS), self::FOCUS), 'addons' => $this->addons(array_keys(self::KINDS))];
    }

    /** @return array<string, mixed> */
    private function everything(): array
    {
        $plans = $this->plans(array_keys(self::KINDS), self::FOCUS);
        // Two marketplaces that are open, for the example on the page; the store's own count is the third.
        // Those a shop in India knows best come first.
        $markets = collect($this->marketplaces())->sortBy(static function (string $name): int {
            foreach (['Amazon', 'Flipkart', 'Meesho', 'Myntra'] as $place => $known) {
                if (str_contains($name, $known)) {
                    return $place;
                }
            }

            return 9;
        })->take(2)->values()->all();

        return ['tools' => $this->tools(), 'plans' => $plans, 'free' => $this->free(), 'from' => $this->cheapest($plans), 'instead' => array_intersect_key(FunnelPages::INSTEAD, $this->tools()),
            'markets' => $this->switches->on('inventory') ? $markets : []];
    }

    /** @return array<string, mixed> */
    private function services(): array
    {
        $open = ['booking' => $this->switches->on('calendar'), 'chatbot' => $this->switches->on('ai') && $this->switches->on('ai.chatbot')];
        $setups = [];
        foreach (app(StartSetups::class)->all() as $key => $setup) {
            $words = FunnelPages::SETUPS[$key] ?? null;
            $can = $open + ['site' => $this->switches->on($setup['site'] === 'makecommerce' ? 'new.store' : 'new.website')];
            $parts = $words === null ? [] : array_intersect_key($words['parts'], array_filter($can));
            if ($parts !== []) {
                $setups[$key] = ['name' => $setup['name'], 'parts' => $parts] + $words;
            }
        }
        // The shop first: most visitors sell something.
        $setups = array_replace(array_intersect_key(FunnelPages::SETUPS, $setups), $setups);

        return ['setups' => $setups, 'done' => $this->byHand(), 'email' => $this->company()['email'] ?? null, 'free' => $this->free()];
    }

    /** @return array<string, mixed> */
    private function pricing(): array
    {
        $works = array_values(array_filter(FeatureCatalog::WORKS, fn (string $key): bool => ! $this->switches->hidesFeature($key)));
        $free = $this->freeLimits();
        $compare = [];
        foreach (self::KINDS as $kind => $label) {
            $plans = $this->catalog()->where('category', $kind)->values();
            $rows = [];
            foreach ($works as $key) {
                $cells = $plans->map(static function (object $p) use ($key): ?string {
                    $feature = $p->features->get($key);

                    return $feature === null || $feature->limit_quantity === 0 ? null : FeatureCatalog::amount($key, $feature->limit_quantity === null ? null : (int) $feature->limit_quantity);
                })->all();
                if (array_filter($cells) !== []) {
                    $rows[FeatureCatalog::label($key)] = [array_key_exists($key, $free) && $free[$key] !== 0 ? FeatureCatalog::amount($key, $free[$key]) : null, ...$cells];
                }
            }
            if ($rows !== []) {
                $compare[$kind] = ['names' => $plans->pluck('name')->all(), 'rows' => $rows];
            }
        }

        return ['plans' => $this->plans(array_keys(self::KINDS), self::FOCUS), 'addons' => $this->addons(array_keys(self::KINDS)), 'compare' => $compare, 'free' => $this->free()];
    }

    /** What somebody has without a plan, as lines. @return list<string> */
    private function free(): array
    {
        $limits = $this->freeLimits();
        $lines = [];
        foreach (['sites.count', 'products.count', 'storage.media_bytes', 'calendar.event_types'] as $key) {
            if (($limits[$key] ?? 0) !== 0 && ! $this->switches->hidesFeature($key)) {
                $lines[] = FeatureCatalog::line($key, $limits[$key]);
            }
        }
        $credits = (int) config('platform_billing.free_credits');
        if (($limits['ai.assistants'] ?? 0) !== 0 && $credits > 0 && ! $this->switches->hidesFeature('ai.assistants')) {
            $lines[] = 'A chatbot with '.$credits.' AI credits to try it';
        }

        return $lines;
    }

    /** @return array<string, ?int> */
    private function freeLimits(): array
    {
        return config('platform_billing.free') + (array) config('platform_billing.free_tools');
    }

    /** The lowest monthly price on sale, such as "₹499 a month". @param array<string, array{plans: list<array<string, mixed>>}> $plans */
    private function cheapest(array $plans): ?string
    {
        $months = collect($plans)->flatMap(static fn (array $set): array => $set['plans'])->pluck('prices.monthly')->filter();

        return $months->isEmpty() ? null : Money::format((int) $months->min()).' a month';
    }

    /** Work the platform owner does for a customer and sells as an add-on. @return list<array{id: string, name: string, summary: ?string, price: string}> */
    private function byHand(): array
    {
        try {
            return BillingAddon::query()->where('active', true)->whereNull('feature_key')->where('repeats', false)->orderBy('once_minor')->get()
                ->map(static fn (BillingAddon $a): array => ['id' => (string) $a->id, 'name' => $a->name, 'summary' => $a->summary, 'price' => Money::format($a->once_minor)])->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /**
     * Plans on sale by kind of site, with the lines that matter on this page.
     *
     * @param  list<string>  $categories
     * @param  list<string>  $focus  feature keys
     * @return array<string, array{label: string, plans: list<array<string, mixed>>}>
     */
    private function plans(array $categories, array $focus): array
    {
        $shown = array_values(array_filter($focus, fn (string $key): bool => in_array($key, FeatureCatalog::WORKS, true) && ! $this->switches->hidesFeature($key)));
        $kinds = [];
        foreach ($categories as $category) {
            $plans = $this->catalog()->where('category', $category)->map(static function (object $plan) use ($shown): array {
                $month = $plan->prices['monthly'] ?? null;
                $year = $plan->prices['annual'] ?? null;
                $lines = [];
                foreach ($shown as $key) {
                    $feature = $plan->features->get($key);
                    if ($feature !== null && $feature->limit_quantity !== 0) {
                        $lines[] = FeatureCatalog::line($key, $feature->limit_quantity === null ? null : (int) $feature->limit_quantity);
                    }
                }

                return [
                    'id' => $plan->id, 'prices' => $plan->prices, 'name' => $plan->name, 'summary' => $plan->summary, 'best' => (bool) $plan->highlighted, 'lines' => $lines,
                    'price' => Money::format($month ?? $year), 'per' => $month !== null ? 'a month' : 'a year',
                    'year' => $month !== null && $year !== null ? 'or '.Money::format($year).' a year' : null,
                ];
            })->values()->all();
            if ($plans !== []) {
                $kinds[$category] = ['label' => self::KINDS[$category], 'plans' => $plans];
            }
        }

        return $kinds;
    }

    /** @param list<string> $categories @param ?list<string> $features only add-ons that give one of these @return list<array{name: string, summary: ?string, price: string}> */
    private function addons(array $categories, ?array $features = null): array
    {
        try {
            return BillingAddon::query()->where('active', true)->where(static fn ($q) => $q->whereNull('category')->orWhereIn('category', $categories))->orderBy('name')->get()
                ->reject(fn (BillingAddon $a): bool => $a->feature_key !== null && ($this->switches->hidesFeature($a->feature_key) || ($features !== null && ! in_array($a->feature_key, $features, true))))
                ->map(static fn (BillingAddon $a): array => ['name' => $a->name, 'summary' => $a->summary, 'price' => match (true) {
                    ! $a->repeats => Money::format($a->once_minor).' once',
                    $a->monthly_minor !== null => Money::format($a->monthly_minor).' a month',
                    default => Money::format($a->annual_minor).' a year',
                }])->values()->all();
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** The page must open even when the plans cannot be read. */
    private function catalog(): Collection
    {
        try {
            return $this->catalog ??= $this->billing->catalog();
        } catch (Throwable $e) {
            report($e);

            return $this->catalog = collect();
        }
    }

    /** Marketplaces customers can connect now, by name. @return list<string> */
    private function marketplaces(): array
    {
        $names = [];
        foreach (ToolCatalog::all() as $key => $tool) {
            if (($tool['at'] ?? null) === 'platform.marketplaces' && $key !== 'inventory.other' && $this->switches->on($key)) {
                $names[] = $tool['label'];
            }
        }

        return $names;
    }

    /** @param list<string> $names */
    private function sentence(array $names): string
    {
        $last = array_pop($names);

        return $names === [] ? (string) $last : implode(', ', $names).' and '.$last;
    }

    /** Who is behind the platform, or null until the owner filled it in (App\Services\Company). @return ?array<string, ?string> */
    private function company(): ?array
    {
        $d = $this->company->details();

        return filled($d['legal_name'] ?? null) && filled($d['email'] ?? null) ? ['name' => $d['legal_name'], 'city' => $d['city'] ?? null, 'story' => $d['story'] ?? null, 'email' => $d['email']] : null;
    }
}
