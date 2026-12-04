<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView;

/**
 * A YouTube or Vimeo video shown as a still poster. Nothing loads from the video host until the
 * visitor presses play (storefront.js swaps the poster for the player); other hosts are refused.
 */
final class Video extends SectionType
{
    public function key(): string { return 'video'; }

    public function name(): string { return 'Video'; }

    public function group(): string { return 'media'; }

    public function description(): string { return 'A YouTube or Vimeo video that loads only when a visitor presses play.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading', 300),
            Field::text('url', 'YouTube or Vimeo address', 300)->help('Paste the address from your browser, e.g. https://www.youtube.com/watch?v=… or https://vimeo.com/…'),
            Field::image('poster', 'Cover picture (optional)')->help('Shown until the visitor presses play. Without one, a plain cover in your accent colour is used.'),
            Field::select('ratio', 'Shape', ['16x9' => 'Wide (16:9)', '4x3' => 'Standard (4:3)', '1x1' => 'Square']),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Watch'];
    }

    /** An address that is not a YouTube or Vimeo video is refused on save (empty is allowed). */
    public function validate(array $settings): array
    {
        $url = trim((string) ($settings['url'] ?? ''));

        return $url !== '' && SectionView::video($url) === null
            ? ['url' => 'Use the address of a YouTube or Vimeo video, e.g. https://www.youtube.com/watch?v=…']
            : [];
    }

    /** Hidden until the address is a YouTube or Vimeo video. */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $video = SectionView::video((string) ($settings['url'] ?? ''));

        return $video === null ? null : ['video' => $video];
    }
}
