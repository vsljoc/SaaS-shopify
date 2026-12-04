<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

final class RichText extends SectionType
{
    public function key(): string { return 'rich-text'; }

    public function name(): string { return 'Text'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'A heading and formatted paragraphs, lists and links.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 140),
            Field::richtext('body', 'Text'),
            Field::select('layout', 'Layout', [
                'beside' => 'Heading beside the text (template style)',
                'stacked' => 'Heading above the text',
            ])->help('Beside: the first paragraph is set large, like an introduction.'),
            Field::select('width', 'Width (heading above the text)', ['narrow' => 'Reading width', 'wide' => 'Full width']),
            Field::select('align', 'Alignment (heading above the text)', ['left' => 'Left', 'center' => 'Centred']),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40)->help('Lets menus link to this section, e.g. "about" for /#about.'),
        ];
    }

    public function defaults(): array
    {
        return ['heading' => 'About us', 'body' => '<p>Tell visitors who you are and what makes your work different.</p><p>A second paragraph can say how you work, where you are and how to reach you.</p>'];
    }
}
