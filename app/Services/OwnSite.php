<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Site\TemplateRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Modules\Tanent\Repositories\TenantInterface;
use Throwable;

/**
 * The platform's own website: one ordinary site whose published pages answer on the platform's own address
 * (/pricing-offer instead of a customer address), so sales and landing pages are made in the page builder
 * (design/notes/OWN_SITE.md). Its home page replaces the hand-written one only while that is switched on.
 *
 * Nothing of it is live until a person publishes it in the editor: the AI connector can only save drafts there.
 */
final class OwnSite
{
    public const SETTING = 'own_site';

    /** @var array{site_id: ?string, home: bool}|null read once per request */
    private ?array $saved = null;

    private ?Tenant $site = null;

    public function __construct(
        private readonly PlatformSettingsRepository $settings,
        private readonly TenantInterface $tenants,
        private readonly TemplateRegistry $templates,
    ) {}

    /** The site, also while it is being set up. */
    public function site(): ?Tenant
    {
        $id = $this->saved()['site_id'];

        return $id === null ? null : ($this->site ??= Tenant::query()->find($id));
    }

    /** Its id, without reading the site itself. */
    public function id(): ?string
    {
        return $this->saved()['site_id'];
    }

    /** The site once visitors could see it. */
    public function live(): ?Tenant
    {
        return $this->site()?->status === 'active' ? $this->site() : null;
    }

    public function is(Tenant|string $site): bool
    {
        $id = $this->saved()['site_id'];

        return $id !== null && $id === (string) ($site instanceof Tenant ? $site->getKey() : $site);
    }

    /** Its home page is shown instead of the hand-written one. */
    public function homeIsOn(): bool
    {
        return $this->saved()['home'];
    }

    /**
     * Address of one of its pages on the platform's own address: the one this request came to, or APP_URL when the
     * request is on a customer's address or there is none (a queued job).
     */
    public function url(string $slug = ''): string
    {
        $request = request();
        $root = $request && in_array($request->getHost(), config('tenancy.central_domains'), true) ? $request->getSchemeAndHttpHost() : rtrim((string) config('app.url'), '/');

        return $root.'/'.ltrim($slug, '/');
    }

    /** Starts the site from a business template. It stays empty for visitors until somebody publishes it. */
    public function setUp(User $actor): Tenant
    {
        Gate::forUser($actor)->authorize('manage-templates');
        $existing = $this->site();
        if ($existing && $existing->status !== 'provisioning_failed') {
            throw ValidationException::withMessages(['site' => 'The website already exists.']);
        }
        $all = $this->templates->allFor('dynamic_website');
        $template = isset($all['dynamic-business-professional']) ? 'dynamic-business-professional' : (string) array_key_first($all);
        $slug = 'studio-site';
        for ($n = 2; Tenant::query()->where('slug', $slug)->exists(); $n++) {
            $slug = 'studio-site-'.$n;
        }
        $site = $this->tenants->reserve($actor, mb_substr(config('platform.name').' website', 0, 60), $slug, 'dynamic_website', $template, apart: true);
        $this->write(['site_id' => (string) $site->getKey(), 'home' => false], $actor);
        $this->site = $site;

        return $site;
    }

    public function useAsHome(User $actor, bool $on): void
    {
        Gate::forUser($actor)->authorize('manage-templates');
        if ($this->site() === null) {
            throw ValidationException::withMessages(['site' => 'Set up the website first.']);
        }
        $this->write(['home' => $on] + $this->saved(), $actor);
    }

    private function write(array $value, User $actor): void
    {
        $this->settings->write(self::SETTING, ['site_id' => $value['site_id'], 'home' => (bool) $value['home']], (int) $actor->getKey());
        $this->saved = ['site_id' => $value['site_id'], 'home' => (bool) $value['home']];
    }

    /** @return array{site_id: ?string, home: bool} */
    private function saved(): array
    {
        if ($this->saved === null) {
            try {
                $saved = $this->settings->read(self::SETTING);
            } catch (Throwable) {
                // Customer sites must open even when the setting cannot be read: then there is no own website.
                $saved = [];
            }
            $this->saved = ['site_id' => is_string($saved['site_id'] ?? null) ? $saved['site_id'] : null, 'home' => (bool) ($saved['home'] ?? false)];
        }

        return $this->saved;
    }
}
