<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\SectionType;

/**
 * Things in order of time: a notice board or work history ("lines": the date beside the words), or
 * a day or story told step by step ("journey": large times down a line that fills as the visitor
 * scrolls, a picture on the other side). Dates are the owner's own words, nothing expires.
 */
final class DatesList extends SectionType
{
    public function key(): string { return 'dates-list'; }

    public function name(): string { return 'Dates and timeline'; }

    public function group(): string { return 'text'; }

    public function description(): string { return 'Events, notices, past jobs or the steps of a day, each with its date or time.'; }

    public function fields(): array
    {
        return [
            Field::text('heading', 'Heading', 120),
            Field::textarea('text', 'Text under the heading (optional)', 300),
            Field::select('layout', 'Layout', ['lines' => 'Lines: date, then the words', 'journey' => 'Journey: a line with large times and pictures']),
            Field::text('link_label', 'Link beside the heading (optional)', 40),
            Field::link('link', 'That link opens'),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function blocks(): array
    {
        return ['entry' => ['name' => 'Entry', 'max' => 30, 'fields' => [
            Field::text('date', 'Date or time', 40)->help('In your words: 12 January, 2021 to 2024, or 6:10 am.')->required(),
            Field::text('title', 'Title', 120)->required(),
            Field::textarea('text', 'Text (optional)', 400),
            Field::text('tag', 'Small label (optional)', 30)->help('e.g. Holiday, Full time or Included.'),
            Field::image('image', 'Picture (journey layout)'),
            Field::link('link', 'Title opens (optional)'),
        ]]];
    }

    public function defaults(): array
    {
        return ['heading' => 'What is on'];
    }

    public function defaultBlocks(): array
    {
        $entry = static fn (string $date, string $title, string $text): array => ['type' => 'entry', 'settings' => compact('date', 'title', 'text')];

        return [
            $entry('12 January', 'Open house', 'Come and look around between 10 am and 4 pm.'),
            $entry('26 January', 'Closed for the holiday', 'We are back the next morning.'),
            $entry('14 February', 'An evening with live music', 'Doors open at 7 pm.'),
        ];
    }
}
