<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TemplatePackService;
use Illuminate\Console\Command;
use Throwable;

/** Writes released templates to resources/template-packs/<key>/ (design/notes/TEMPLATES.md §6). */
class ExportTemplatePacks extends Command
{
    protected $signature = 'templates:export {keys* : Template keys, e.g. corsa-motors} {--path= : Folder for the packs (default resources/template-packs)}';

    protected $description = 'Export released templates as packs (template.json + pictures) that can be committed and imported elsewhere';

    public function handle(TemplatePackService $packs): int
    {
        $directory = (string) ($this->option('path') ?: TemplatePackService::defaultDirectory());
        $failures = 0;
        foreach ((array) $this->argument('keys') as $key) {
            try {
                $done = $packs->export((string) $key, $directory);
                $this->info(sprintf('%s: v%d exported to %s (%d pictures, %d files)', $key, $done['version'], $done['path'], $done['pictures'], $done['files']));
            } catch (Throwable $failure) {
                $failures++;
                $this->error(sprintf('%s: %s', $key, $failure->getMessage()));
            }
        }

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
