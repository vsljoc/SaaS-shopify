<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Repositories\SiteProjectRepository;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\TemplateDemo;

/** Published projects, newest first: case studies (business) or selected work (creative). */
final class Projects extends SectionType
{
    public function key(): string { return 'projects'; }

    public function name(): string { return 'Projects'; }

    public function group(): string { return 'work'; }

    public function description(): string { return 'Your published projects, newest first, each linking to its page.'; }

    public function kinds(): array
    {
        return [self::KIND_WEBSITE];
    }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::range('limit', 'How many projects', 1, 24, 6),
            Field::select('layout', 'Layout', ['grid' => 'Template style', 'horizontal' => 'One per row, picture beside the text', 'featured' => 'Newest project larger', 'carousel' => 'Carousel, one at a time in the middle']),
            Field::select('card_icon', 'Link cue', ['arrow' => 'Arrow', 'plus' => 'Plus', 'none' => 'None']),
            Field::select('fit', 'Picture fit', ['cover' => 'Fill the area', 'contain' => 'Show the whole picture']),
            Field::toggle('show_count', 'Show how many projects there are', true),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Selected work', 'anchor' => 'work'];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $limit = max(1, min(24, (int) ($settings['limit'] ?? 6)));
        if ($context->demo) {
            $all = collect(TemplateDemo::projects($context));
            $projects = $all->take($limit)->values();
            $total = $all->count();
        } else {
            $repository = app(SiteProjectRepository::class);
            $projects = $repository->publishedForCurrentTenant($limit);
            $total = $projects->count() < $limit ? $projects->count() : $repository->publishedCountForCurrentTenant();
        }

        return $projects->isEmpty() ? null : ['projects' => $projects, 'total' => $total];
    }
}
