<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Middleware\InitializeActiveTenant;
use App\Models\Tenant\SitePage;
use App\Services\OwnSite;
use App\Services\SalesSite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * /sitemap.xml: the published pages visitors can open. On a customer's address those of that site, on the platform's
 * own address its home page and the pages of its own website (App\Services\OwnSite).
 */
final class SitemapController extends Controller
{
    public function __invoke(Request $request, InitializeActiveTenant $initialize, OwnSite $own, SalesSite $sales): Response
    {
        $base = $request->getSchemeAndHttpHost();
        if (! in_array($request->getHost(), config('tenancy.central_domains'), true)) {
            return $initialize->handle($request, fn (): Response => $this->xml($base, $this->pages() + array_fill_keys(array_keys(app(\App\Services\SiteBusiness::class)->pages()), null)));
        }
        $pages = [];
        if ($site = $own->live()) {
            tenancy()->initialize($site);
            try {
                $pages = $this->pages();
            } catch (Throwable $failure) {
                report($failure);
            } finally {
                tenancy()->end();
            }
        }
        // The home page is always there: the hand-written one, or the own website's.
        unset($pages['']);

        return $this->xml($base, ['' => null] + $pages + array_fill_keys($sales->addresses(), null));
    }

    /** @return array<string, ?string> address => day of the last change */
    private function pages(): array
    {
        try {
            $posts = \Illuminate\Support\Facades\Schema::connection('tenant')->hasTable('site_posts')
                ? \App\Models\Tenant\SitePost::query()->live()->orderByDesc('published_at')->limit(2000)->get(['slug', 'updated_at'])->mapWithKeys(static fn ($post): array => ['blog/'.$post->slug => $post->updated_at?->toDateString()])->all() : [];

            return SitePage::query()->whereNotNull('published')
                ->where(fn ($q) => $q->where('visible', true)->orWhere('kind', SitePage::KIND_HOME))
                ->orderBy('sort_order')->orderBy('id')->limit(2000)->get(['slug', 'published_at'])
                ->mapWithKeys(static fn (SitePage $page): array => [(string) $page->slug => $page->published_at?->toDateString()])->all() + ($posts === [] ? [] : ['blog' => reset($posts)] + $posts);
        } catch (Throwable) {
            // A site from before the page builder has no pages table.
            return [];
        }
    }

    /** @param array<string, ?string> $pages */
    private function xml(string $base, array $pages): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($pages as $slug => $changed) {
            $xml .= '  <url><loc>'.htmlspecialchars($base.'/'.$slug, ENT_XML1).'</loc>'.($changed ? '<lastmod>'.$changed.'</lastmod>' : '').'</url>'."\n";
        }

        return response($xml.'</urlset>'."\n", 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
