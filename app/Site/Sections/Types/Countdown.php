<?php

declare(strict_types=1);

namespace App\Site\Sections\Types;

use App\Site\Sections\Field;
use App\Site\Sections\RenderContext;
use App\Site\Sections\SectionType;
use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * An offer with a clock counting down: days, hours, minutes and seconds to the end of the week, the
 * end of the day or a date the owner sets, beside a picture. The page is drawn with the time left
 * at that moment; storefront.js ([data-sf-countdown]) keeps it ticking and starts the next week or
 * day when one ends. A fixed date that has passed shows the "ended" line instead of the clock.
 */
final class Countdown extends SectionType
{
    public const ZONES = ['Asia/Kolkata' => 'India (IST)', 'Asia/Dubai' => 'Gulf (GST)', 'Asia/Singapore' => 'Singapore', 'Europe/London' => 'United Kingdom', 'America/New_York' => 'US Eastern', 'UTC' => 'UTC'];

    public function key(): string { return 'countdown'; }

    public function name(): string { return 'Offer countdown'; }

    public function group(): string { return 'commerce'; }

    public function description(): string { return 'An offer with a clock counting down to its end, beside a picture.'; }

    public function fields(): array
    {
        return [
            Field::text('eyebrow', 'Small line above the heading', 80),
            Field::text('heading', 'Heading', 120)->required(),
            Field::textarea('text', 'Text', 400),
            Field::select('mode', 'Counts down to', ['week' => 'The end of each week (Sunday night)', 'day' => 'The end of each day (midnight)', 'date' => 'A date I set'], 'week'),
            Field::text('ends_at', 'Offer ends (for "A date I set")', 16)->help('Like 2026-12-31 23:59.'),
            Field::select('zone', 'Time zone', self::ZONES, 'Asia/Kolkata'),
            Field::text('ended_text', 'Shown after the date has passed', 120),
            Field::text('button_label', 'Button label (optional)', 40),
            Field::link('button_link', 'Button link'),
            Field::image('image', 'Picture'),
            Field::select('image_side', 'Picture', ['right' => 'On the right', 'left' => 'On the left']),
            Field::color('background', 'Background'),
            Field::text('anchor', 'Section link name (optional)', 40),
        ];
    }

    public function defaults(): array
    {
        return ['eyebrow' => 'Deal of the week', 'heading' => 'Grab this week’s best offer', 'text' => 'Say what is on offer and until when.', 'mode' => 'week', 'ended_text' => 'This offer has ended. Watch this space for the next one.', 'button_label' => 'Order now'];
    }

    public function validate(array $settings): array
    {
        if (($settings['mode'] ?? 'week') === 'date' && self::parse((string) ($settings['ends_at'] ?? ''), self::zone($settings)) === null) {
            return ['ends_at' => 'Enter the end as a date and time like 2026-12-31 23:59.'];
        }

        return [];
    }

    public function data(array $settings, array $blocks, RenderContext $context): ?array
    {
        $zone = self::zone($settings);
        $now = new DateTimeImmutable('now', $zone);
        $mode = in_array($settings['mode'] ?? 'week', ['week', 'day', 'date'], true) ? $settings['mode'] : 'week';
        $repeat = 0;
        if ($mode === 'date') {
            $end = self::parse((string) ($settings['ends_at'] ?? ''), $zone) ?? $now;
        } elseif ($mode === 'day') {
            $end = $now->setTime(0, 0)->modify('+1 day');
            $repeat = 86400;
        } else {
            // Monday 00:00 after this week's Sunday ("end of Sunday night").
            $end = $now->setTime(0, 0)->modify('next monday');
            $repeat = 604800;
        }
        $left = max(0, $end->getTimestamp() - $now->getTimestamp());

        return [
            'end' => $end->getTimestamp(),
            'repeat' => $repeat,
            'ended' => $mode === 'date' && $left === 0,
            'left' => [intdiv($left, 86400), intdiv($left % 86400, 3600), intdiv($left % 3600, 60), $left % 60],
            'ends_label' => ($mode === 'date' ? $end : $end->modify('-1 minute'))->format('l j M, g:i a'),
        ];
    }

    private static function zone(array $settings): DateTimeZone
    {
        $zone = (string) ($settings['zone'] ?? '');

        return new DateTimeZone(isset(self::ZONES[$zone]) ? $zone : 'Asia/Kolkata');
    }

    private static function parse(string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        $value = trim($value);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}( \d{1,2}:\d{2})?$/', $value)) {
            return null;
        }
        try {
            $date = DateTimeImmutable::createFromFormat(str_contains($value, ' ') ? '!Y-m-d G:i' : '!Y-m-d', $value, $zone);
        } catch (Throwable) {
            return null;
        }
        if (! $date || DateTimeImmutable::getLastErrors()) {
            return null;
        }

        return str_contains($value, ' ') ? $date : $date->setTime(23, 59);
    }
}
