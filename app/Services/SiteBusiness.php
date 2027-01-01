<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\StoreSettingsRepository;
use App\Site\Policies;
use App\Support\Gst;
use Illuminate\Support\Facades\Gate;
use Throwable;

/**
 * Who stands behind a site: for its legal pages (App\Site\Policies), invoices and GST. Kept in the site's own
 * settings. The platform's own website uses the platform's details (App\Services\Company).
 */
final class SiteBusiness
{
    public const KEY = 'business';

    public const FIELDS = ['legal_name', 'address', 'city', 'email', 'phone', 'hours', 'gstin', 'officer', 'return_days', 'return_paid_by', 'dispatch_days', 'delivery_days', 'gst_on', 'gst_rate'];

    private const START = ['return_days' => 7, 'return_paid_by' => 'buyer', 'dispatch_days' => 2, 'delivery_days' => 7, 'gst_on' => false, 'gst_rate' => 1800, 'changed' => null];

    /** @var array<string, array<string, mixed>> */
    private array $read = [];

    public function __construct(private readonly StoreSettingsRepository $settings, private readonly OwnSite $own, private readonly Company $company) {}

    /** Of the site whose page is being made. @return array<string, mixed> */
    public function current(): array
    {
        $id = (string) tenancy()->tenant?->getKey();

        return $this->read[$id] ??= array_filter(rescue(fn (): array => $this->settings->readCurrentTenant(self::KEY), [], false), 'filled') + self::START;
    }

    /** @return array<string, mixed> */
    public function of(Tenant $site): array
    {
        return array_filter($this->settings->read($site, self::KEY), 'filled') + self::START;
    }

    /** @param array<string, mixed> $given */
    public function save(User $actor, Tenant $site, array $given, string $zone): void
    {
        Gate::forUser($actor)->authorize('manage', $site);
        $this->settings->write($site, self::KEY, array_intersect_key($given, array_flip(self::FIELDS)) + ['changed' => now()->local()->format('j F Y')]);
        $site->update(['timezone' => $zone]);
        app(\App\Support\Clock::class)->forget();
        $this->read = [];
    }

    /** GST is worked out only with a number to put on the invoice. @param array<string, mixed> $who @return ?int the usual rate */
    public static function taxRate(array $who): ?int
    {
        return ($who['gst_on'] ?? false) && preg_match(Gst::GSTIN, (string) ($who['gstin'] ?? '')) ? (int) $who['gst_rate'] : null;
    }

    /** The legal pages of this site that can be opened. @return array<string, string> address => title */
    public function pages(): array
    {
        try {
            $site = tenancy()->tenant;
            if ($this->own->is($site)) {
                return $this->company->pages();
            }
            if (Policies::missing($this->current()) !== []) {
                return [];
            }

            return $site->site_type === 'ecommerce' ? Policies::TITLES : array_diff_key(Policies::TITLES, ['shipping-policy' => 1]);
        } catch (Throwable $e) {
            report($e);

            return [];
        }
    }

    /** @return ?array<string, mixed> */
    public function page(string $slug, string $brand): ?array
    {
        $site = tenancy()->tenant;
        if (! isset(Policies::TITLES[$slug])) {
            return null;
        }

        return $this->own->is($site) ? $this->company->page($slug) : Policies::page($slug, $site->site_type === 'ecommerce' ? 'store' : 'website', $brand, $this->current());
    }
}
