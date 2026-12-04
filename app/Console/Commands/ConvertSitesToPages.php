<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\SiteConversionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Moves each active site's old single-page design (`presentation`) into page-builder pages and
 * the theme. Sites that already have pages are skipped unless --force (which replaces their
 * pages, revisions and theme). The old presentation row is kept for rollback.
 */
class ConvertSitesToPages extends Command
{
    protected $signature = 'sites:convert-to-pages {--site= : Only this site (id or address, e.g. kora)} {--force : Replace pages a site already has}';

    protected $description = 'Convert old single-page site designs to page-builder pages';

    public function handle(SiteConversionService $conversion): int
    {
        $sites = MigrateSites::sites($this->option('site'));
        if ($sites->isEmpty()) {
            $this->warn('No active site matched.');

            return $this->option('site') ? self::FAILURE : self::SUCCESS;
        }
        $failures = 0;
        foreach ($sites as $site) {
            try {
                $result = $conversion->convert($site, (bool) $this->option('force'));
                $this->line(match ($result['status']) {
                    'converted' => sprintf('%s: converted, %d page(s), %s', $site->slug, $result['pages'], $result['published'] ? 'home page and theme published' : 'draft only (was never published)'),
                    'skipped' => sprintf('%s: skipped, already has pages (use --force to replace them)', $site->slug),
                    default => sprintf('%s: skipped, page tables missing (run sites:migrate first)', $site->slug),
                });
            } catch (Throwable $failure) {
                $failures++;
                Log::error('Site conversion failed', ['tenant_id' => $site->id, 'exception_type' => $failure::class, 'message' => $failure->getMessage()]);
                $this->error(sprintf('%s: failed (%s: %s)', $site->slug, $failure::class, Str::limit($failure->getMessage(), 300)));
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
