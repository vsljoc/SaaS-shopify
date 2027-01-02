<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Billing\FeatureCatalog;
use App\Platform\ToolCatalog;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/** The list of tools that can be switched off stays complete and free of typing mistakes. */
final class ToolCatalogTest extends TestCase
{
    /** Signed-in screens that are never switched off. A new screen belongs in ToolCatalog, or here. */
    private const ALWAYS_ON = [
        'dashboard', 'start', 'start.*', 'sites.index', 'settings.*', 'logout', 'verification.*', 'invitations.*', 'platform.*', 'templates.preview',
        // "Find anything" leaves out what is switched off by itself (ToolShellTest).
        'find',
        // Setup guides leave out the features that are switched off.
        'guides.*',
        // Refunds, disconnecting a calendar and calendar links of bookings already made keep working.
        'calendar.payments.webhook', 'calendar.payments.retry-refund', 'calendar.feed', 'calendar.connections.destroy',
        // Parts used by several screens of a site.
        'sites.provisioning', 'sites.preview', 'sites.media.*', 'sites.samples.*', 'sites.editor.products',
        // The law and payment gateways ask for these.
        'sites.business', 'sites.business.*', 'sites.activity',
        // A site belongs to its owner, whatever is switched off.
        'sites.ownership', 'sites.ownership.*', 'handover.*',
        // A payment somebody has started, for the wallet or a plan, can always be finished.
        'payments.*',
    ];

    public function test_every_entry_is_complete(): void
    {
        foreach (ToolCatalog::all() as $key => $tool) {
            $parent = $tool['parent'] ?? null;
            $this->assertTrue($parent ? isset(ToolCatalog::all()[$parent]['group']) : isset(ToolCatalog::GROUPS[$tool['group']]), $key);
            $this->assertNotSame('', $tool['label'], $key);
            foreach ($tool['needs'] ?? [] as $need) {
                $this->assertNotNull(ToolCatalog::find($need), $key);
            }
            foreach ($tool['features'] ?? [] as $feature) {
                $this->assertTrue(FeatureCatalog::known($feature), $key.': '.$feature);
            }
            $this->assertSame(isset($tool['public']), isset($tool['visitors']), $key);
        }
    }

    public function test_every_route_pattern_names_a_real_route(): void
    {
        $names = array_keys(Route::getRoutes()->getRoutesByName());
        foreach (ToolCatalog::all() as $key => $tool) {
            foreach ([...$tool['routes'] ?? [], ...$tool['except'] ?? [], ...$tool['public'] ?? []] as $pattern) {
                $this->assertNotEmpty(array_filter($names, fn ($name) => Str::is($pattern, $name)), $key.': no route is called '.$pattern);
            }
        }
    }

    /** An address of the tool hides the same page on every customer's site, so none may take one a template uses. */
    public function test_no_address_of_the_tool_takes_a_page_of_a_template(): void
    {
        foreach ([...glob(resource_path('templates/*.json')), ...glob(resource_path('template-packs/*/template.json'))] as $file) {
            $template = json_decode((string) file_get_contents($file), true);
            foreach (($template['preset'] ?? $template)['pages'] ?? [] as $page) {
                $this->assertFalse(\App\Site\PageSlugs::isReserved((string) $page['slug']), $file.': '.$page['slug']);
            }
        }
    }

    public function test_every_signed_in_screen_can_be_switched_off_or_is_always_on_by_choice(): void
    {
        $patterns = array_merge(self::ALWAYS_ON, ...array_values(array_map(fn ($tool) => $tool['routes'] ?? [], ToolCatalog::all())));
        $missing = [];
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            if (in_array('auth', $route->gatherMiddleware(), true) && ! Str::is($patterns, $name)) {
                $missing[] = $name;
            }
        }
        $this->assertSame([], $missing);
    }

    public function test_every_blocked_route_passes_the_check(): void
    {
        $router = app('router');
        foreach (Route::getRoutes()->getRoutesByName() as $name => $route) {
            foreach (ToolCatalog::all() as $tool) {
                if (Str::is($tool['routes'] ?? [], $name) && ! Str::is($tool['except'] ?? [], $name)) {
                    $this->assertContains(\App\Http\Middleware\BlockSwitchedOffTools::class, $router->gatherRouteMiddleware($route), $name);
                }
            }
        }
    }

    public function test_screens_and_services_only_ask_for_tools_that_exist(): void
    {
        $asked = [];
        foreach (['resources/views', 'app', 'Modules'] as $folder) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path($folder), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if (in_array($file->getFilename(), ['ToolCatalog.php', 'AppServiceProvider.php'], true)) {
                    continue; // Only mention @tool in a comment.
                }
                $code = (string) file_get_contents($file->getPathname());
                preg_match_all('/@tool\(\'([a-z._]+)\'\)|(?:ToolSwitches::class\)|\$tools|\$this->tools)->(?:on|switchedOn)\(\'([a-z._]+)\'\)/', $code, $m);
                array_push($asked, ...array_filter([...$m[1], ...$m[2]]));
                $this->assertSame(substr_count($code, '@tool('), substr_count($code, '@endtool'), $file->getPathname());
            }
        }
        $this->assertNotEmpty($asked);
        $this->assertSame([], array_values(array_diff(array_unique($asked), ToolCatalog::keys())));
    }
}
