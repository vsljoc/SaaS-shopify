<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\OwnSite;
use App\Services\SiteEditorService;
use App\Services\SitePageService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Platform console → Website: the platform's own sales and landing pages (App\Services\OwnSite). Drafts, also those
 * an AI app saved, are looked at and put live here. Nothing else puts them live.
 */
final class PlatformWebsiteController extends Controller
{
    /** Asked at every request: a controller can outlive one, and the setting is remembered per request. */
    private function own(): OwnSite
    {
        return app(OwnSite::class);
    }

    public function show(Request $request, SiteEditorService $editor): View
    {
        $site = $this->own()->site();
        $state = $site?->status === 'active' ? $editor->state($request->user(), $site) : null;

        return view('platform.website', [
            'site' => $site,
            'pages' => array_map(fn (array $page): array => $page + ['address' => $this->own()->url((string) $page['slug'])], $state['pages'] ?? []),
            'designWaits' => $state !== null && ($state['theme_status'] ?? 'live') !== 'live',
            'publishedAt' => $state['published_at'] ?? null,
            'home' => $this->own()->homeIsOn(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->own()->setUp($request->user());

        return redirect()->route('platform.website')->with('status', 'The website is being set up. Nobody sees it until you publish it.');
    }

    public function home(Request $request): RedirectResponse
    {
        $on = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $this->own()->useAsHome($request->user(), $on);

        return redirect()->route('platform.website')->with('status', $on
            ? 'Visitors now get the home page of this website, as soon as it is published.' : 'Visitors get the built-in home page again.');
    }

    public function publish(Request $request, SitePageService $pages): RedirectResponse
    {
        $site = $this->own()->live();
        abort_unless($site, 404);
        $done = $pages->publish($request->user(), $site);
        $count = count($done['pages']);

        return redirect()->route('platform.website')->with('status', $count === 0 && ! $done['theme']
            ? 'Nothing was waiting: everything is live already.' : 'Live now: '.$count.' '.($count === 1 ? 'page' : 'pages').($done['theme'] ? ' and the design' : '').'.');
    }
}
