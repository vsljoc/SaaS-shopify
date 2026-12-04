<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

final class Announcement extends SectionType
{
    public function key(): string { return 'announcement'; }

    public function name(): string { return 'Announcement bar'; }

    public function group(): string { return 'layout'; }

    public function isGlobal(): bool { return true; }

    public function fields(): array
    {
        return [
            Field::toggle('enabled', 'Show the announcement bar', false),
            Field::text('text', 'Message', 140)->help('One short line above the header, for delivery or an offer.'),
            Field::link('link', 'Link (optional)'),
        ];
    }

    public function defaults(): array
    {
        return ['text' => 'Free delivery on orders over ₹1,500'];
    }

    /** Hidden when switched off or empty (the editor shows a note in its place). */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return ($settings['enabled'] ?? false) && trim((string) ($settings['text'] ?? '')) !== '' ? [] : null;
    }
}
