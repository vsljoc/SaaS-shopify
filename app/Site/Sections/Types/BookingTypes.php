<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Services\SiteConnections;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

/**
 * What visitors can book, from the booking pages the owner connected to this site (Booking & chat in the site
 * admin). Always the live meeting types; picking a time happens on the booking page.
 */
final class BookingTypes extends SectionType
{
    public function key(): string { return 'booking'; }

    public function name(): string { return 'Booking'; }

    public function group(): string { return 'contact'; }

    public function description(): string { return 'The meetings and appointments visitors can book, from your calendar.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading (optional)', 300),
            Field::select('layout', 'Layout', ['cards' => 'Cards', 'list' => 'List']),
            Field::text('button_label', 'Button text', 24),
            Field::toggle('details', 'Show each description', true),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Book a time', 'button_label' => 'Book'];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        if ($context->demo) {
            return null;
        }
        $pages = app(SiteConnections::class)->publicPages($context->site)
            ->filter(fn ($page) => $page->eventTypes->isNotEmpty())->values();

        return $pages->isEmpty() ? null : ['pages' => $pages];
    }
}
