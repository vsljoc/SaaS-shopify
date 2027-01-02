<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TemplatePackService;
use Illuminate\Console\Command;
use Throwable;

/**
 * Loads template packs from resources/template-packs/<key>/ as releases (design/notes/TEMPLATES.md
 * §6). A new key becomes a published template; an existing one changes only with --replace.
 * Every release on the server runs it with --missing, which adds the packs that are not here yet
 * and leaves all others (hidden ones too) as they are.
 */
class ImportTemplatePacks extends Command
{
    protected $signature = 'templates:import {keys?* : Pack folder names, e.g. corsa-motors (with --missing: default all)} {--path= : Folder holding the packs (default resources/template-packs)} {--replace : Release the pack as the next version of a template that already exists} {--missing : Only add packs whose template is not here yet}';

    protected $description = 'Import template packs as released templates';

    public function handle(TemplatePackService $packs): int
    {
        if (tenancy()->initialized) {
            $this->error('Run this outside any tenant context.');

            return self::FAILURE;
        }
        $directory = rtrim((string) ($this->option('path') ?: TemplatePackService::defaultDirectory()), '/');
        $keys = array_values(array_unique(array_map(static fn ($key): string => basename((string) $key), (array) $this->argument('keys'))));
        if ($this->option('missing')) {
            if ($this->option('replace')) {
                $this->error('Use --missing or --replace, not both.');

                return self::FAILURE;
            }
            $keys = $packs->missing($keys === [] ? $packs->keys($directory) : $keys);
            if ($keys === []) {
                $this->info('Every template pack is already here.');

                return self::SUCCESS;
            }
        } elseif ($keys === []) {
            $this->error('Name the packs to import, or use --missing to add every pack that is not here yet.');

            return self::FAILURE;
        }
        $failures = 0;
        foreach ($keys as $key) {
            try {
                $done = $packs->import($directory.'/'.$key, null, (bool) $this->option('replace'));
                $this->info(sprintf('%s: %s as v%d', $done['key'], $done['created'] ? 'added' : 'replaced', $done['version']));
            } catch (Throwable $failure) {
                $failures++;
                $this->error(sprintf('%s: %s', $key, $failure->getMessage()));
            }
        }

        $this->line(sprintf('%d of %d template packs imported.', count($keys) - $failures, count($keys)));

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
