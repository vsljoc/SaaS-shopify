<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Catalogue\TopCategories;
use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;

final class Footer extends SectionType
{
    public function key(): string { return 'footer'; }

    public function name(): string { return 'Footer'; }

    public function group(): string { return 'layout'; }

    public function isGlobal(): bool { return true; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Name in the footer', 80),
            Field::textarea('text', 'Footer text', 280)->help('Address, opening hours or a short line about you.'),
            Field::text('email', 'Contact email (optional)', 254),
            Field::text('phone', 'Phone (optional)', 40),
            Field::toggle('show_menu', 'Show the footer menu', true),
            Field::select('layout', 'Layout', ['auto' => 'Template style', 'columns' => 'Logo and text, then columns of links with headings'])->help('Columns shows the footer menu, your link columns and your categories side by side.'),
            Field::image('logo', 'Logo (columns layout, optional)'),
            Field::text('menu_heading', 'Heading over the footer menu (columns layout)', 40),
            Field::toggle('show_categories', 'A column with your top categories (online stores)', false),
            Field::text('categories_heading', 'Heading over the categories', 40),
            Field::textarea('address', 'Address (optional)', 200),
            Field::text('whatsapp', 'WhatsApp number for a chat button (optional)', 20)->help('With country code, like +91 98765 43210. A round WhatsApp button then stays at the bottom corner of every page.'),
            Field::text('whatsapp_message', 'First message in that chat', 120),
            Field::toggle('back_to_top', 'A "back to top" button after scrolling', false),
            // RULE: templates leave these three empty (App\Site\NoAppViews); only an owner with an app fills them.
            Field::text('app_heading', 'Line above the app buttons', 60),
            Field::link('app_ios', 'App Store link (optional)'),
            Field::link('app_android', 'Google Play link (optional)'),
            Field::text('fine_print', 'Small print', 160)->help('Leave empty to show © with the year and your site name.'),
        ];
    }

    public function blocks(): array
    {
        return [
            'column' => [
                'name' => 'Link column',
                'max' => 3,
                'fields' => [
                    Field::text('heading', 'Heading', 40),
                    Field::text('label_1', 'Link 1 label', 40),
                    Field::link('link_1', 'Link 1 opens'),
                    Field::text('label_2', 'Link 2 label', 40),
                    Field::link('link_2', 'Link 2 opens'),
                    Field::text('label_3', 'Link 3 label', 40),
                    Field::link('link_3', 'Link 3 opens'),
                    Field::text('label_4', 'Link 4 label', 40),
                    Field::link('link_4', 'Link 4 opens'),
                    Field::text('label_5', 'Link 5 label', 40),
                    Field::link('link_5', 'Link 5 opens'),
                    Field::text('label_6', 'Link 6 label', 40),
                    Field::link('link_6', 'Link 6 opens'),
                ],
            ],
            'social' => [
                'name' => 'Social link',
                'max' => 8,
                'fields' => [
                    Field::select('network', 'Network', ['instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'pinterest' => 'Pinterest', 'whatsapp' => 'WhatsApp', 'behance' => 'Behance', 'dribbble' => 'Dribbble']),
                    Field::link('link', 'Profile address'),
                ],
            ],
        ];
    }

    /** The categories column. */
    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        return ['categories' => ($settings['show_categories'] ?? false) ? TopCategories::links($context, 8) : []];
    }

    public function validate(array $settings): array
    {
        $digits = preg_replace('/\D+/', '', (string) ($settings['whatsapp'] ?? ''));
        if (trim((string) ($settings['whatsapp'] ?? '')) !== '' && (strlen((string) $digits) < 8 || strlen((string) $digits) > 15)) {
            return ['whatsapp' => 'Enter the WhatsApp number with its country code, like +91 98765 43210.'];
        }

        return [];
    }
}
