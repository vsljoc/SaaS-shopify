<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Repositories\SitePageRepository;
use App\Repositories\SiteThemeRepository;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Stores used to get a builder page at /shop (slug "shop", or "shop-2" once the word was
 * reserved). /shop is now the store's own product listing (design/notes/STORE.md §2), so that
 * page can never be reached. This removes it (draft and published) and points every link that
 * opened it at /shop instead: header and footer menus, the announcement, buttons on other pages,
 * in the draft and the published versions alike. A header search icon that opened it now opens
 * /search. Nothing else changes; running it again does nothing.
 */
class RetireShopPage extends Command
{
    public const SLUGS = ['shop', 'shop-2'];

    protected $signature = 'sites:retire-shop-page {--site= : Only this site (id or address, e.g. kora)} {--dry-run : Show what would change without saving}';

    protected $description = 'Remove the old "shop" builder page from stores and point its links at /shop';

    public function handle(SitePageRepository $pages, SiteThemeRepository $themes): int
    {
        if (tenancy()->initialized) {
            $this->error('Run this outside any tenant context.');

            return self::FAILURE;
        }
        $sites = MigrateSites::sites($this->option('site'))->where('site_type', 'ecommerce')->values();
        if ($sites->isEmpty()) {
            $this->warn('No active online store matched.');

            return $this->option('site') ? self::FAILURE : self::SUCCESS;
        }

        $dry = (bool) $this->option('dry-run');
        $failures = 0;
        foreach ($sites as $site) {
            try {
                $this->retire($site, $pages, $themes, $dry);
            } catch (Throwable $failure) {
                $failures++;
                Log::error('Retiring the shop page failed', ['tenant_id' => $site->id, 'exception_type' => $failure::class, 'message' => $failure->getMessage()]);
                $this->error(sprintf('%s: failed (%s: %s)', $site->slug, $failure::class, Str::limit($failure->getMessage(), 300)));
            }
        }
        $this->info(sprintf('%d store(s) checked, %d failed%s.', $sites->count(), $failures, $dry ? ' (dry run, nothing saved)' : ''));

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function retire(Tenant $site, SitePageRepository $pages, SiteThemeRepository $themes, bool $dry): void
    {
        tenancy()->initialize($site);
        try {
            if (! $pages->tablesExistForCurrentTenant()) {
                $this->line($site->slug.': no pages yet, skipped');

                return;
            }
            $db = DB::connection('tenant');
            $db->transaction(function () use ($db, $site, $pages, $themes, $dry): void {
                $retired = SitePage::query()->whereIn('slug', self::SLUGS)->where('kind', '!=', 'home')->lockForUpdate()->get(['id', 'slug', 'title']);
                if ($retired->isEmpty()) {
                    $this->line($site->slug.': nothing to do');

                    return;
                }
                $ids = $retired->pluck('id')->map('intval')->all();
                $document = $themes->lockedCurrent($db);
                $before = $this->menus($document, $retired);

                $changed = 0;
                foreach (['draft', 'published'] as $version) {
                    if (is_array($document[$version] ?? null)) {
                        $search = $document[$version]['sections']['header']['settings']['search_link'] ?? null;
                        $searchOpenedIt = is_array($search) && ($search['kind'] ?? null) === 'page' && in_array((int) ($search['page'] ?? 0), $ids, true);
                        $document[$version] = $this->relink($document[$version], $ids, $changed);
                        if ($searchOpenedIt) {
                            // The search icon opened the retired page's search box: the search page replaces it.
                            $document[$version]['sections']['header']['settings']['search_link'] = ['kind' => 'url', 'page' => null, 'url' => '/search'];
                        }
                    }
                }
                $others = SitePage::query()->whereNotIn('id', $ids)->lockForUpdate()->get();
                foreach ($others as $page) {
                    $count = 0;
                    $draft = is_array($page->draft) ? $this->relink($page->draft, $ids, $count) : $page->draft;
                    $published = is_array($page->published) ? $this->relink($page->published, $ids, $count) : $page->published;
                    if ($count > 0) {
                        $changed += $count;
                        if (! $dry) {
                            // Saved as is: relinking changes no content, so the page keeps its publish state.
                            $page->forceFill(['draft' => $draft, 'published' => $published])->saveQuietly();
                        }
                    }
                }

                $this->line(sprintf('%s: %s %s, %d link%s now open /shop', $site->slug, $dry ? 'would remove' : 'removed',
                    $retired->map(fn (SitePage $p) => '/'.$p->slug.' ("'.$p->title.'")')->implode(', '), $changed, $changed === 1 ? '' : 's'));
                $after = $this->menus($document, collect());
                foreach ($before as $key => $line) {
                    $this->line('  before '.$key.': '.$line);
                    $this->line('  after  '.$key.': '.$after[$key]);
                }
                if ($dry) {
                    return;
                }
                $themes->write($db, $document);
                foreach ($ids as $id) {
                    $pages->delete($site, $id);
                }
            });
        } finally {
            tenancy()->end();
        }
    }

    /** Every link value that opens one of $ids (a page link) now opens /shop. */
    private function relink(array $value, array $ids, int &$count): array
    {
        if (($value['kind'] ?? null) === 'page' && array_key_exists('page', $value) && in_array((int) $value['page'], $ids, true)) {
            $count++;

            return ['kind' => 'url', 'page' => null, 'url' => '/shop'];
        }
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->relink($item, $ids, $count);
            }
        }

        return $value;
    }

    /** "Shop → page "Shop", About → /about …" for the header and footer menus and the search icon. @return array<string, string> */
    private function menus(array $document, $retired): array
    {
        $describe = function (mixed $link) use ($retired): string {
            return match (is_array($link) ? ($link['kind'] ?? 'none') : 'none') {
                'page' => ($p = $retired->firstWhere('id', (int) $link['page'])) ? 'page /'.$p->slug : 'page #'.(int) $link['page'],
                'url' => (string) $link['url'],
                'none' => 'nothing',
                default => $link['kind'].' #'.(int) ($link['id'] ?? 0),
            };
        };
        $out = [];
        foreach (['draft', 'published'] as $version) {
            $theme = $document[$version] ?? null;
            if (! is_array($theme)) {
                continue;
            }
            foreach (['header', 'footer'] as $menu) {
                $items = [];
                foreach (is_array($theme['menus'][$menu] ?? null) ? $theme['menus'][$menu] : [] as $item) {
                    $items[] = ($item['label'] ?? '').' → '.$describe($item['link'] ?? null);
                }
                $out["$version $menu menu"] = $items === [] ? '(empty)' : implode(' | ', $items);
            }
            $out["$version search icon"] = $describe($theme['sections']['header']['settings']['search_link'] ?? null);
        }

        return $out;
    }
}
