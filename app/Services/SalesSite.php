<?php

declare(strict_types=1);

namespace App\Services;

use App\Billing\FeatureCatalog;
use App\Models\BillingAddon;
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
    private const KINDS = ['ecommerce' => 'Online store', 'dynamic_website' => 'Business website'];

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
        return [...array_keys($this->tools()), SalesPages::ABOUT, ...array_keys($this->company->pages())];
    }

    /** @return ?array{0: string, 1: array<string, mixed>} view and its data, or null when there is no such page */
    public function page(string $slug): ?array
    {
        if ($slug === SalesPages::ABOUT) {
            return ['sales.about', ['company' => $this->company()]];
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
                    'name' => $plan->name, 'summary' => $plan->summary, 'best' => (bool) $plan->highlighted, 'lines' => $lines,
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
