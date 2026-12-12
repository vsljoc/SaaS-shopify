<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TemplatePackService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Loads template packs from resources/template-packs/<key>/ as releases (design/notes/TEMPLATES.md
 * §6). A new key becomes a published template; an existing one changes only with --replace.
 */
class ImportTemplatePacks extends Command
{
    protected $signature = 'templates:import {keys* : Pack folder names, e.g. corsa-motors} {--path= : Folder holding the packs (default resources/template-packs)} {--replace : Release the pack as the next version of a template that already exists}';

    protected $description = 'Import template packs as released templates';

    public function handle(TemplatePackService $packs): int
    {
        if (tenancy()->initialized) {
            $this->error('Run this outside any tenant context.');

            return self::FAILURE;
        }
        $directory = rtrim((string) ($this->option('path') ?: TemplatePackService::defaultDirectory()), '/');
        $failures = 0;
        foreach ((array) $this->argument('keys') as $key) {
            try {
                $done = $packs->import($directory.'/'.basename((string) $key), null, (bool) $this->option('replace'));
                $this->info(sprintf('%s: %s as v%d', $done['key'], $done['created'] ? 'added' : 'replaced', $done['version']));
            } catch (Throwable $failure) {
                $failures++;
                $this->error(sprintf('%s: %s', $key, $failure->getMessage()));
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
