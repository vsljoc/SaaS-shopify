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
            Field::select('position', 'Where it shows', ['top' => 'A bar above the header', 'float' => 'A floating note at the bottom that visitors can close'], 'top'),
            Field::text('button_label', 'Button 1 label (optional)', 40)->help('Outlined buttons beside the message, e.g. "Become a partner".'),
            Field::link('button_link', 'Button 1 link'),
            Field::text('button2_label', 'Button 2 label (optional)', 40),
            Field::link('button2_link', 'Button 2 link'),
        ];
    }

    public function defaults(): array
    {
        return ['text' => 'Free delivery on orders over ₹1,500'];
    }

    /** Hidden when switched off or with neither a message nor a button (the editor shows a note in its place). */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        if (! ($settings['enabled'] ?? false)) {
            return null;
        }
        $buttons = [];
        foreach (['button', 'button2'] as $key) {
            $label = trim((string) ($settings[$key.'_label'] ?? ''));
            $href = $label !== '' ? $context->href($settings[$key.'_link'] ?? null) : null;
            if ($href) {
                $buttons[] = ['field' => $key.'_label', 'label' => $label, 'href' => $href];
            }
        }

        return trim((string) ($settings['text'] ?? '')) !== '' || $buttons !== [] ? ['buttons' => $buttons] : null;
    }
}
