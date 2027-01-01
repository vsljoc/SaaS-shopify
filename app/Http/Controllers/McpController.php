<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ChecksMcpRights;
use App\Models\Tenant;
use App\Services\Mcp\McpKeys;
use App\Services\Mcp\McpSession;
use App\Services\UserTemplateService;
use App\Site\Sections\Renderer;
use App\Site\SiteRenderContextFactory;
use App\Site\TemplateAssets;
use App\Site\TemplateDemo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/** Connect AI (design/notes/MCP.md): a person's connected apps and keys, what was done with them, and their own templates. */
final class McpController extends Controller
{
    use ChecksMcpRights;

    public function __construct(private readonly McpKeys $keys, private readonly UserTemplateService $templates) {}

    public function index(Request $r): Response
    {
        $user = $r->user();
        $sites = McpSession::sitesOf($user);
        [$apps, $keys] = $this->keys->list($user)->partition(static fn (object $k): bool => $k->client_id !== null);

        return response()->view('mcp.index', [
            'room' => $this->keys->missing($user), 'apps' => $apps, 'keys' => $keys, 'newKey' => $this->revealed($r), 'activity' => $this->keys->activity($user),
            'sites' => $sites, 'siteNames' => array_column(array_map(static fn (Tenant $s): array => ['id' => $s->id, 'name' => $s->store_name], $sites), 'name', 'id'),
            'templates' => $this->templates->list($user), 'endpoint' => route('api.mcp'),
        ])->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $r): RedirectResponse
    {
        $d = $this->rights($r, ['name' => ['required', 'string', 'max:80']]);
        $key = $this->keys->create($r->user(), $d['name'], $d['scopes'], $d['sites'], $d['days']);
        // Shown once: it waits encrypted for this person only, for 10 minutes, and is removed when shown. The token
        // in the address is useless without their session.
        $token = Str::random(32);
        Cache::put('mcp-reveal:'.$r->user()->id.':'.$token, Crypt::encryptString($key), 600);

        return redirect()->to(route('mcp.index', ['reveal' => $token]).'#keys')->with('status', 'Key created. Copy it now: it will not be shown again.');
    }

    public function destroy(Request $r, int $id): RedirectResponse
    {
        abort_unless($this->keys->revoke($r->user(), $id), 404);

        return redirect()->route('mcp.index')->with('status', 'Removed. It stopped working at once.');
    }

    public function destroyTemplate(Request $r, string $id): RedirectResponse
    {
        $this->templates->delete($r->user(), $id);

        return redirect()->route('mcp.index')->with('status', 'Template deleted. Sites made with it stay as they are.');
    }

    /** One of the person's own templates with its pictures, in memory like a gallery preview: no site is made. ?page=<address> */
    public function preview(Request $r, string $id, SiteRenderContextFactory $contexts, Renderer $renderer, TemplateAssets $assets): View
    {
        $template = $this->templates->find($r->user(), $id);
        try {
            $preset = $this->templates->build($template);
        } catch (ValidationException|InvalidArgumentException) {
            abort(404); // The section library changed since; it can still be corrected through the connector.
        }
        $slug = is_string($r->query('page')) ? trim($r->query('page'), '/') : '';
        $work = $template->kind !== 'ecommerce' && str_starts_with($slug, 'work/') ? substr($slug, 5) : null;
        $page = collect($preset['pages'])->firstWhere('slug', $slug);
        abort_unless(is_array($page) || $work !== null, 404);

        // Links between its pages stay inside the preview.
        $path = static fn (string $slug): string => ltrim(route('mcp.templates.preview', ['id' => $template->id] + ($slug === '' ? [] : ['page' => $slug]), false), '/');
        $slugs = [];
        foreach ($preset['pages'] as $item) {
            $slugs[(int) $item['id']] = $path((string) $item['slug']);
        }
        $theme = $preset['theme'];
        $theme['_home'] = '/'.$path('');
        $theme['_pages'] = array_map(static fn (string $p): string => '/'.$p, array_combine(array_column($preset['pages'], 'slug'), array_values($slugs)));
        if ($template->kind !== 'ecommerce') {
            for ($n = 1, $all = max(6, count($preset['samples']['projects'] ?? [])); $n <= $all; $n++) {
                $theme['_work']['sample-'.$n] = '/'.$path('work/sample-'.$n);
            }
        }
        $site = new Tenant;
        $site->site_type = $template->kind;
        $site->platform_host = $r->getHost();
        $site->store_name = (string) ($theme['sections']['header']['settings']['brand'] ?? $template->name);
        $ctx = $contexts->forDemo($site, $theme, $slugs, array_filter($r->only(['about', 'deal', 'beds', 'budget', 'q', 'sort']), 'is_string'), $assets->resolve($preset['assets']), $preset['samples'] ?? null);
        $shared = ['currentUrl' => '/'.$path($slug), 'ribbon' => ['back' => route('mcp.index').'#templates', 'backLabel' => 'Back to your templates', 'name' => $template->name, 'use' => null, 'useLabel' => null]];
        if ($work !== null) {
            return view('sites.project-detail', (TemplateDemo::projectPage($ctx, $preset['pages'], $work) ?? abort(404)) + $shared);
        }

        return view('sites.page', ['ctx' => $ctx, 'html' => $renderer->render($page['sections'], $ctx), 'page' => $page] + $shared);
    }

    private function revealed(Request $r): ?string
    {
        $token = (string) $r->query('reveal');
        $key = preg_match('/^[A-Za-z0-9]{32}$/', $token) ? Cache::pull('mcp-reveal:'.$r->user()->id.':'.$token) : null;

        return $key ? Crypt::decryptString($key) : null;
    }
}
