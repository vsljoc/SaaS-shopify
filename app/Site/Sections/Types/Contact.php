<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use App\Site\Sections\SectionView;

final class Contact extends SectionType
{
    public function key(): string { return 'contact'; }

    public function name(): string { return 'Contact'; }

    public function group(): string { return 'contact'; }

    public function description(): string { return 'Your email set large, with phone, address and a map link.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text', 360),
            Field::text('email', 'Email', 254)->help('Shown large and opens the visitor’s email app. Leave it empty to use the email in your footer.'),
            Field::text('phone', 'Phone (optional)', 40),
            Field::textarea('address', 'Address (optional)', 300),
            Field::link('map_link', 'Map link (optional)'),
            Field::text('button_label', 'Button label', 40),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'Questions? Write to us', 'button_label' => 'Write to us', 'anchor' => 'contact'];
    }

    /** Hidden while there is no way to reach the owner. An empty email falls back to the footer's. */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $email = SectionView::email($settings['email'] ?? '')
            ?? SectionView::email($context->theme['sections']['footer']['settings']['email'] ?? '');
        $tel = SectionView::tel($settings['phone'] ?? '');
        $address = trim((string) ($settings['address'] ?? ''));

        return $email === null && $tel === null && $address === '' ? null : ['email' => $email, 'tel' => $tel];
    }
}
