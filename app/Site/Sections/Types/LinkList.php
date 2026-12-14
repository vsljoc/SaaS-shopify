<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * A directory of links in two to four columns, e.g. "Hotels in Goa", "Hotels in Jaipur". An entry with
 * links under it opens and closes (<details>, so it works without script); one without is a plain
 * link. Good for destinations, services by city or any long list of pages.
 */
final class LinkList extends SectionType
{
    public const LINKS = 6;

    public function key(): string { return 'link-list'; }

    public function name(): string { return 'Link directory'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'A long list of links in columns; entries can open to show more links.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::text('subheading', 'Line under the heading (optional)', 120),
            Field::textarea('text', 'Text (optional)', 600),
            Field::range('columns', 'Columns on a computer', 2, 4, 3),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        $fields = [
            Field::text('title', 'Title', 80)->required(),
            Field::link('link', 'Title link (when there are no links under it)'),
        ];
        for ($n = 1; $n <= self::LINKS; $n++) {
            $fields[] = Field::text('label_'.$n, 'Link '.$n.' label', 60);
            $fields[] = Field::link('link_'.$n, 'Link '.$n);
        }

        return ['entry' => ['name' => 'Entry', 'max' => 36, 'fields' => $fields]];
    }

    public function defaults(): array
    {
        return ['heading' => 'Stays by destination'];
    }

    public function defaultBlocks(): array
    {
        $entry = fn (string $title) => ['type' => 'entry', 'settings' => ['title' => $title, 'link' => null]];

        return [$entry('Goa'), $entry('Jaipur'), $entry('Udaipur')];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        if ($blocks === []) {
            return null;
        }
        $entries = [];
        foreach ($blocks as $i => $block) {
            $b = $block['settings'] ?? [];
            $links = [];
            for ($n = 1; $n <= self::LINKS; $n++) {
                $label = trim((string) ($b['label_'.$n] ?? ''));
                $href = $context->href($b['link_'.$n] ?? null);
                if ($label !== '' && $href) {
                    $links[] = ['label' => $label, 'url' => $href];
                }
            }
            $entries[$i] = ['title' => trim((string) ($b['title'] ?? '')), 'url' => $context->href($b['link'] ?? null), 'links' => $links];
        }

        return ['entries' => $entries];
    }
}
