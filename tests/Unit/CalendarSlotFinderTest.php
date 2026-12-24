<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Calendar\Clock;
use App\Services\Calendar\SlotFinder;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/** Ported from the build pack's calendar.test.mjs: the PHP port must give the same answers. */
class CalendarSlotFinderTest extends TestCase
{
    private const NOW = '2027-01-01T00:00:00Z';

    private static function host(array $over = []): array
    {
        return array_replace([
            'id' => 'h1',
            'schedule' => ['timezone' => 'Asia/Kolkata', 'weekly' => ['tue' => [['start' => '09:00', 'end' => '12:00']]], 'overrides' => []],
            'bookings' => [], 'busy' => [], 'holidays' => [],
        ], $over);
    }

    private static function type(array $over = []): array
    {
        return array_replace(['id' => 'e1', 'kind' => 'one_on_one', 'durations' => [60], 'minNoticeMinutes' => 0, 'maxAdvanceDays' => 60, 'bufferBefore' => 0, 'bufferAfter' => 0], $over);
    }

    /** Tuesday 5 January in India, as UTC start times. */
    private static function slots(array $type, array $hosts, ?string $now = null, ?int $duration = null): array
    {
        return (new SlotFinder)->listSlots($type, $hosts, '2027-01-04T18:30:00Z', '2027-01-05T18:30:00Z', $now ?? self::NOW, $duration);
    }

    private static function starts(array $type, array $hosts, ?string $now = null, ?int $duration = null): array
    {
        return array_map(fn ($s) => gmdate('H:i', $s['start']), self::slots($type, $hosts, $now, $duration));
    }

    private static function withOverride(array $override): array
    {
        $h = self::host();
        $h['schedule']['overrides'] = ['2027-01-05' => $override];

        return $h;
    }

    public function test_working_hours_become_utc_slots(): void
    {
        $this->assertSame(['03:30', '04:30', '05:30'], self::starts(self::type(), [self::host()]));
    }

    public function test_a_slot_interval_shorter_than_the_meeting_offers_more_start_times(): void
    {
        $this->assertCount(5, self::starts(self::type(['slotInterval' => 30]), [self::host()]));
    }

    public function test_several_durations_use_the_chosen_one_and_refuse_unknown_ones(): void
    {
        $this->assertCount(6, self::starts(self::type(['durations' => [60, 30]]), [self::host()], null, 30));
        $this->expectException(InvalidArgumentException::class);
        self::starts(self::type(), [self::host()], null, 45);
    }

    public function test_summer_time_in_london(): void
    {
        $this->assertSame('2027-01-05T09:00:00Z', Clock::iso(Clock::zonedToUtc('2027-01-05', '09:00', 'Europe/London')));
        $this->assertSame('2027-07-06T08:00:00Z', Clock::iso(Clock::zonedToUtc('2027-07-06', '09:00', 'Europe/London')));
    }

    public function test_clock_change_days_keep_the_right_hours(): void
    {
        $ny = fn (string $d) => Clock::iso(Clock::zonedToUtc($d, '09:00', 'America/New_York'));
        $this->assertSame('2027-03-13T14:00:00Z', $ny('2027-03-13'));
        $this->assertSame('2027-03-14T13:00:00Z', $ny('2027-03-14'));
        $this->assertSame('2027-11-07T14:00:00Z', $ny('2027-11-07'));
    }

    public function test_minimum_notice_and_maximum_advance_days(): void
    {
        $this->assertSame(['04:30', '05:30'], self::starts(self::type(['minNoticeMinutes' => 240]), [self::host()], '2027-01-05T00:30:00Z'));
        $this->assertSame([], self::starts(self::type(['maxAdvanceDays' => 3]), [self::host()]));
    }

    public function test_holiday_closed_date_other_hours_and_blocked_time(): void
    {
        $this->assertSame([], self::starts(self::type(), [self::host(['holidays' => ['2027-01-05']])]));
        $this->assertSame([], self::starts(self::type(), [self::withOverride(['closed' => true])]));
        $this->assertSame(['09:30'], self::starts(self::type(), [self::withOverride(['ranges' => [['start' => '15:00', 'end' => '16:00']]])]));
        $this->assertSame(['03:30', '05:30'], self::starts(self::type(), [self::withOverride(['blocks' => [['start' => '10:15', 'end' => '10:45']]])]));
    }

    public function test_blocking_part_of_a_normally_closed_day_does_not_open_it(): void
    {
        $h = self::host(['schedule' => ['timezone' => 'Asia/Kolkata', 'weekly' => [], 'overrides' => ['2027-01-05' => ['blocks' => [['start' => '10:00', 'end' => '11:00']]]]]]);
        $this->assertSame([], self::starts(self::type(), [$h]));
    }

    public function test_existing_bookings_buffers_and_outside_calendars(): void
    {
        $b = ['start' => '2027-01-05T04:30:00Z', 'end' => '2027-01-05T05:30:00Z', 'eventTypeId' => 'other'];
        $this->assertSame(['03:30', '05:30'], self::starts(self::type(), [self::host(['bookings' => [$b]])]));
        $this->assertSame(['05:30'], self::starts(self::type(['bufferAfter' => 10]), [self::host(['bookings' => [$b]])]));
        $this->assertSame(['03:30'], self::starts(self::type(), [self::host(['bookings' => [$b + ['bufferAfter' => 10]]])]));
        $this->assertSame(['03:30', '05:30'], self::starts(self::type(), [self::host(['busy' => [$b]])]));
    }

    public function test_limits_per_day_and_per_week_are_enforced(): void
    {
        $b = ['start' => '2027-01-05T03:30:00Z', 'end' => '2027-01-05T04:30:00Z', 'eventTypeId' => 'e1'];
        $this->assertSame([], self::starts(self::type(['maxPerDay' => 1]), [self::host(['bookings' => [$b]])]));
        $this->assertCount(2, self::starts(self::type(['maxPerDay' => 2]), [self::host(['bookings' => [$b]])]));
        $monday = ['start' => '2027-01-04T03:30:00Z', 'end' => '2027-01-04T04:30:00Z'] + $b;
        $this->assertSame([], self::starts(self::type(['maxPerWeek' => 1]), [self::host(['bookings' => [$monday]])]));
        $sundayBefore = ['start' => '2027-01-03T03:30:00Z', 'end' => '2027-01-03T04:30:00Z'] + $b;
        $this->assertCount(3, self::starts(self::type(['maxPerWeek' => 1]), [self::host(['bookings' => [$sundayBefore]])]));
    }

    public function test_group_events_show_seats_left_hide_full_sessions_and_count_sessions_for_limits(): void
    {
        $g = self::type(['kind' => 'group', 'seats' => 2, 'maxPerDay' => 1]);
        $b = ['start' => '2027-01-05T03:30:00Z', 'end' => '2027-01-05T04:30:00Z', 'eventTypeId' => 'e1'];
        $one = self::slots($g, [self::host(['bookings' => [$b]])]);
        $this->assertSame([['03:30', 1]], array_map(fn ($s) => [gmdate('H:i', $s['start']), $s['seatsLeft']], $one));
        $this->assertSame([], self::starts($g, [self::host(['bookings' => [$b, $b]])]));
        // One stored session row holding two attendees counts the same as two rows.
        $this->assertSame([], self::starts($g, [self::host(['bookings' => [$b + ['taken' => 2]]])]));
    }

    public function test_round_robin_shows_a_time_when_anyone_is_free(): void
    {
        $busy = [['start' => '2027-01-05T03:30:00Z', 'end' => '2027-01-05T04:30:00Z']];
        $rr = self::slots(self::type(['kind' => 'round_robin']), [self::host(), self::host(['id' => 'h2', 'busy' => $busy])]);
        $this->assertSame([['h1'], ['h1', 'h2'], ['h1', 'h2']], array_column($rr, 'hostIds'));
    }

    public function test_a_meeting_can_cross_touching_ranges_and_midnight(): void
    {
        $h = self::host(['schedule' => ['timezone' => 'UTC', 'weekly' => ['tue' => [['start' => '22:00', 'end' => '24:00']], 'wed' => [['start' => '00:00', 'end' => '02:00']]], 'overrides' => []]]);
        $finder = new SlotFinder;
        $this->assertTrue($finder->isHostFree($h, self::type(), '2027-01-05T23:30:00Z', '2027-01-06T00:30:00Z', self::NOW));
        $this->assertFalse($finder->isHostFree($h, self::type(), '2027-01-06T01:30:00Z', '2027-01-06T02:30:00Z', self::NOW));
    }

    public function test_weighted_pick_follows_the_weights(): void
    {
        $hosts = [['id' => 'a', 'weight' => 3], ['id' => 'b', 'weight' => 1]];
        $this->assertSame('a', SlotFinder::pickWeighted($hosts, fn () => 0.74));
        $this->assertSame('b', SlotFinder::pickWeighted($hosts, fn () => 0.76));
        $this->assertNull(SlotFinder::pickWeighted([]));
    }

    public function test_a_direct_check_never_reuses_windows_from_an_older_schedule(): void
    {
        $finder = new SlotFinder;
        $open = self::host();
        $this->assertTrue($finder->isHostFree($open, self::type(), '2027-01-05T03:30:00Z', '2027-01-05T04:30:00Z', self::NOW));
        $closed = self::withOverride(['closed' => true]);
        $this->assertFalse($finder->isHostFree($closed, self::type(), '2027-01-05T03:30:00Z', '2027-01-05T04:30:00Z', self::NOW));
    }
}
