<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteThemeRepository;
use App\Site\SectionWalker;
use App\Site\SiteRenderContextFactory;
use App\Site\TemplateRegistry;
use App\Site\ThemeValidator;
use App\Support\SiteAccess;
use App\Support\TenantScope;
use Illuminate\Validation\ValidationException;

/**
 * The site-wide parts of the page builder: template, accent, announcement, header, footer, menus
 * and search text, kept as a draft until the owner publishes.
 */
class SiteThemeService
{
    public function __construct(
        private readonly SiteThemeRepository $themes,
        private readonly SitePageRepository $pages,
        private readonly ThemeValidator $validator,
        private readonly SectionWalker $walker,
        private readonly SiteRenderContextFactory $contexts,
        private readonly TemplateRegistry $templates,
    ) {}

    /** The draft theme (the default one for a site that has none yet). */
    public function draft(User $actor, Tenant $site): array
    {
        SiteAccess::authorizeManage($actor, $site);

        return TenantScope::run($site, fn (): array => $this->contexts->draftTheme($site));
    }

    /**
     * Saves the theme draft. Keys left out of $input keep their current draft value, so the
     * editor can save only what changed (e.g. just the menus).
     *
     * @return array{saved_at: string, theme: array}
     */
    public function save(User $actor, Tenant $site, array $input): array
    {
        SiteAccess::authorizeManage($actor, $site);
        $current = TenantScope::run($site, fn (): array => $this->contexts->draftTheme($site));
        $merged = array_replace($current, array_intersect_key($input, array_flip(['template_key', 'accent_token', 'sections', 'menus', 'seo', 'style'])));
        if (is_array($input['sections'] ?? null)) {
            // Global sections not sent keep their draft.
            $merged['sections'] = array_replace(is_array($current['sections'] ?? null) ? $current['sections'] : [], $input['sections']);
        }
        if (is_array($input['menus'] ?? null)) {
            $merged['menus'] = array_replace(is_array($current['menus'] ?? null) ? $current['menus'] : [], $input['menus']);
        }
        $this->assertTemplateSwitch($site, (string) ($current['template_key'] ?? ''), $merged['template_key'] ?? null);
        $theme = $this->validator->validate($merged, (string) $site->site_type, $this->pages->ids($site));
        $savedAt = $this->themes->saveDraft($site, $theme, $this->walker->themeMediaIds($theme));

        return ['saved_at' => $savedAt, 'theme' => $theme];
    }

    /**
     * A site may switch only to a template in the gallery; a template workspace keeps its own
     * template (its style and colours are changed on the template page).
     */
    private function assertTemplateSwitch(Tenant $site, string $current, mixed $next): void
    {
        if (! is_string($next) || $next === $current) {
            return;
        }
        $workspaceOf = collect($this->templates->everyFor((string) $site->site_type))
            ->first(static fn (array $t): bool => $t['workspace_tenant_id'] === (string) $site->getKey());
        if ($workspaceOf !== null) {
            throw ValidationException::withMessages(['template_key' => 'A template draft site keeps its own template. Change its style on the template page.']);
        }
        if (! $this->templates->selectable($next, (string) $site->site_type)) {
            throw ValidationException::withMessages(['template_key' => 'Choose a template for this kind of site.']);
        }
    }
}
