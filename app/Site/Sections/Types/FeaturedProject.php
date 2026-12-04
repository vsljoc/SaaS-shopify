<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Models\SiteProject;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\TemplateDemo;

/** One project set large: the one the owner picks, or the newest published. */
final class FeaturedProject extends SectionType
{
    public function key(): string { return 'featured-project'; }

    public function name(): string { return 'Featured project'; }

    public function group(): string { return 'work'; }

    public function description(): string { return 'One project set large, with its picture and summary.'; }

    public function kinds(): array
    {
        return [self::KIND_WEBSITE];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading (optional)', 120),
            Field::project('project', 'Project')->help('Leave empty to always show your newest project.'),
            Field::text('button_label', 'Link label', 40),
            Field::select('image_side', 'Picture', ['left' => 'On the left', 'right' => 'On the right']),
            Field::select('fit', 'Picture fit', ['cover' => 'Fill the area', 'contain' => 'Show the whole picture']),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Latest project', 'button_label' => 'Read the full story'];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $id = is_numeric($settings['project'] ?? null) ? (int) $settings['project'] : 0;
        if ($context->demo) {
            $all = collect(TemplateDemo::for((string) ($context->template['key'] ?? ''))['projects']);
            $project = ($id > 0 ? $all->first(static fn (object $p) => (int) $p->id === $id) : null) ?? $all->first();
        } else {
            $published = SiteProject::query()->where('status', 'published');
            $project = ($id > 0 ? (clone $published)->whereKey($id)->first() : null)
                ?? (clone $published)->orderByDesc('id')->first();
        }

        return $project ? ['project' => $project] : null;
    }
}
