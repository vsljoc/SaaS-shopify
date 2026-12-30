<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\Holiday;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Schedules;
use App\Services\Calendar\SlotCalendar;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Several sets of hours, special dates, and booking pages with hours of their own. */
final class SchedulesTest extends CalendarTestCase
{
    private const TUESDAY = '2027-01-05';

    private Schedules $schedules;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->schedules = app(Schedules::class);
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
    }

    private function evenings(array $over = []): Schedule
    {
        return Schedule::create(array_replace(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'name' => 'Evenings', 'timezone' => 'Asia/Kolkata',
            'weekly' => ['tue' => [['start' => '18:00', 'end' => '20:00']]], 'overrides' => [], 'is_default' => false], $over));
    }

    private function page(string $slug, array $types, ?Schedule $hours = null): BookingPage
    {
        $page = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => $slug, 'title' => ucfirst($slug), 'schedule_id' => $hours?->id]);
        $page->eventTypes()->sync(collect($types)->mapWithKeys(fn ($t, $i) => [$t->id => ['position' => $i]])->all());

        return $page;
    }

    /** Start times of one day in India, on the booking page's calendar. */
    private function times($type, ?BookingPage $page, string $day = self::TUESDAY): array
    {
        return array_column(app(SlotCalendar::class)->week($type, 'Asia/Kolkata', 60, 0, page: $page)['days'][$day], 'time');
    }

    public function test_one_meeting_type_has_different_times_on_two_pages(): void
    {
        $type = $this->eventType();
        $day = $this->page('day', [$type]);
        $evening = $this->page('evening', [$type], $this->evenings());

        $this->assertSame(['09:00', '10:00', '11:00', '12:00', '13:00', '14:00', '15:00', '16:00'], $this->times($type, $day));
        $this->assertSame(['18:00', '19:00'], $this->times($type, $evening));
        $this->assertSame([], $this->times($type, $evening, '2027-01-06')); // Evenings are on Tuesdays only.

        $this->get('/book/evening/'.$type->slug.'?tz=Asia/Kolkata')->assertOk()->assertSee('18:00')->assertDontSee('>09:00<', false);
        $this->get('/book/day/'.$type->slug.'?tz=Asia/Kolkata')->assertOk()->assertSee('09:00')->assertDontSee('>18:00<', false);
    }

    public function test_a_time_outside_the_pages_hours_cannot_be_booked_or_moved_to(): void
    {
        $type = $this->eventType();
        $evening = $this->page('evening', [$type], $this->evenings());
        $service = app(BookingService::class);
        $at = fn (string $utc) => self::ts('2027-01-05T'.$utc.':00Z');

        try {
            $service->book($type, $evening, $at('03:30'), 60, $this->person(), (string) Str::uuid());
            $this->fail('09:00 is not in the evening hours.');
        } catch (CalendarException) {
            $this->assertSame(0, Booking::query()->count());
        }
        $attendee = $service->book($type, $evening, $at('12:30'), 60, ['timezone' => 'Asia/Kolkata'] + $this->person(), (string) Str::uuid()); // 18:00 IST
        $this->assertSame($evening->id, $attendee->booking->booking_page_id);
        // Someone booked through the evening page also moves within its hours.
        $this->get('/booking/'.$attendee->manage_key.'/reschedule')->assertOk()->assertSee('19:00')->assertDontSee('>09:00<', false);
        try {
            $service->reschedule($attendee->booking, $at('03:30'), $attendee);
            $this->fail('A move must stay in the evening hours.');
        } catch (CalendarException) {
            $this->assertSame($at('12:30'), $attendee->booking->fresh()->starts_at->getTimestamp());
        }
        $service->reschedule($attendee->booking, $at('13:30'), $attendee);
        $this->assertSame($at('13:30'), $attendee->booking->fresh()->starts_at->getTimestamp());
    }

    public function test_page_hours_never_open_a_type_that_is_not_on_the_page_and_days_off_still_block(): void
    {
        $listed = $this->eventType();
        $other = $this->eventType();
        $evening = $this->page('evening', [$listed], $this->evenings());
        // Any type opens under any page's address; it must keep its own hours there.
        $this->assertSame('09:00', $this->times($other, $evening)[0]);

        // A meeting in the evening blocks the evening page, whichever page it came from.
        app(BookingService::class)->book($listed, $evening, self::ts('2027-01-05T12:30:00Z'), 60, $this->person(), (string) Str::uuid());
        $this->assertSame(['19:00'], $this->times($listed, $evening));
        Holiday::create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'day' => self::TUESDAY, 'name' => 'Off', 'is_enabled' => true]);
        $this->assertSame([], $this->times($listed, $evening));
    }

    public function test_a_round_robin_page_uses_its_hours_for_every_host(): void
    {
        $ravi = $this->user('Ravi', 'ravi.host@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $ravi->id, 'role' => 'editor', 'created_at' => now(), 'updated_at' => now()]);
        $type = $this->eventType(['kind' => 'round_robin'], [$this->owner, $ravi]); // Ravi has no hours of their own.
        $evening = $this->page('evening', [$type], $this->evenings());
        $service = app(BookingService::class);
        $hosts = collect(['a@example.test', 'b@example.test'])->map(fn ($email) => $service->book($type, $evening, self::ts('2027-01-05T12:30:00Z'), 60, $this->person($email), (string) Str::uuid())->booking->host_id);
        $this->assertEqualsCanonicalizing([$this->owner->id, $ravi->id], $hosts->all());
        $this->assertSame(['19:00'], $this->times($type, $evening));
    }

    public function test_special_dates_close_a_day_or_give_it_its_own_hours_for_one_set_only(): void
    {
        $type = $this->eventType();
        $day = $this->page('day', [$type]);
        $evening = $this->page('evening', [$type], $hours = $this->evenings());
        $this->schedules->saveDate($this->owner, $this->workspace, $hours->id, self::TUESDAY, false, [['start' => '21:00', 'end' => '22:00'], ['start' => '07:00', 'end' => '08:00'], ['start' => '', 'end' => '']]);
        $this->assertSame(['07:00', '21:00'], $this->times($type, $evening));
        $this->assertSame('09:00', $this->times($type, $day)[0]);

        $this->schedules->saveDate($this->owner, $this->workspace, $hours->id, self::TUESDAY, true, []);
        $this->assertSame([], $this->times($type, $evening));
        $this->schedules->removeDate($this->owner, $this->workspace, $hours->id, self::TUESDAY);
        $this->assertSame(['18:00', '19:00'], $this->times($type, $evening));

        // A date that is normally closed can open; dates that have passed are dropped on the way.
        $hours->refresh()->update(['overrides' => ['2026-12-01' => ['closed' => true]]]);
        $this->schedules->saveDate($this->owner, $this->workspace, $hours->id, '2027-01-10', false, [['start' => '10:00', 'end' => '11:00']]);
        $this->assertSame(['2027-01-10'], array_keys($hours->fresh()->overrides));
        $this->assertSame(['10:00'], $this->times($type, $evening, '2027-01-10'));
    }

    public function test_sets_are_created_copied_named_and_made_default(): void
    {
        $copy = $this->schedules->create($this->owner, $this->workspace, 'Winter', $this->schedule->id);
        $this->assertFalse($copy->is_default);
        $this->assertSame($this->schedule->weekly, $copy->weekly);
        $this->schedules->makeDefault($this->owner, $this->workspace, $copy->id);
        $this->assertSame([$copy->id], Schedule::query()->where('is_default', true)->pluck('id')->all());

        foreach (['winter', ' Winter '] as $name) {
            try {
                $this->schedules->create($this->owner, $this->workspace, $name);
                $this->fail('Two sets cannot share a name.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('name', $e->errors());
            }
        }
        // Someone else's hours are out of reach, for copying too.
        $other = $this->user('Ravi', 'ravi.host@example.test');
        $theirs = $this->scheduleFor($other, $this->workspace);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $this->schedules->create($this->owner, $this->workspace, 'Copied', $theirs->id);
    }

    public function test_hours_in_use_and_the_default_are_not_deleted(): void
    {
        $hours = $this->evenings();
        $page = $this->page('evening', [$this->eventType()], $hours);
        $delete = fn (int $id) => $this->actingAs($this->owner)->from('/calendar/availability')->delete('/calendar/availability/schedules/'.$id.'?workspace='.$this->workspace->id);
        $delete($hours->id)->assertSessionHasErrors(['schedule' => '"Evenings" is still used by the booking page "Evening". Choose other hours there first.']);
        $delete($this->schedule->id)->assertSessionHasErrors('schedule');
        $page->update(['schedule_id' => null]);
        $delete($hours->id)->assertSessionHasNoErrors();
        $this->assertSame([$this->schedule->id], Schedule::query()->pluck('id')->all());
    }

    public function test_the_hours_screen_shows_and_saves_each_set(): void
    {
        $hours = $this->evenings();
        $this->page('evening', [$this->eventType()], $hours);
        $this->actingAs($this->owner);
        $base = '/calendar/availability?workspace='.$this->workspace->id;
        $this->get($base)->assertOk()->assertSee('Working hours')->assertSee('Evenings')->assertSee('Default');
        $this->get($base.'&schedule='.$hours->id)->assertOk()->assertSee('value="18:00"', false)->assertSee('Used by the booking page &quot;Evening&quot;.', false);

        $range = fn (string $a, string $b) => ['start' => $a, 'end' => $b];
        $this->put('/calendar/availability', ['workspace' => $this->workspace->id, 'schedule' => $hours->id, 'name' => 'Late shift', 'timezone' => 'Asia/Dubai',
            'days' => ['tue' => ['open' => 1, 'ranges' => [7 => $range('20:00', '24:00'), 2 => $range('06:00', '08:00'), 3 => $range('12:00', '13:00'), 4 => $range('', '')]]]])->assertSessionHasNoErrors();
        $hours->refresh();
        $this->assertSame(['Late shift', 'Asia/Dubai'], [$hours->name, $hours->timezone]);
        $this->assertSame([['06:00', '08:00'], ['12:00', '13:00'], ['20:00', '24:00']], array_map('array_values', $hours->weekly['tue']));
        $this->assertSame(Schedule::defaultWeekly(), $this->schedule->fresh()->weekly); // The other set is untouched.

        // A bad name changes nothing at all.
        $this->put('/calendar/availability', ['workspace' => $this->workspace->id, 'schedule' => $hours->id, 'name' => 'Working hours', 'timezone' => 'UTC', 'days' => []])->assertSessionHasErrors('name');
        $this->assertSame('Asia/Dubai', $hours->fresh()->timezone);

        $this->post('/calendar/availability/schedules', ['workspace' => $this->workspace->id, 'name' => 'Saturday clinic'])->assertRedirect();
        $this->assertSame(3, Schedule::query()->count());
        $this->post('/calendar/availability/schedules/'.$hours->id.'/dates?workspace='.$this->workspace->id, ['date' => '2027-02-01', 'kind' => 'closed'])->assertSessionHasNoErrors();
        $this->get($base.'&schedule='.$hours->id)->assertSee('Monday 1 February 2027');
        $this->delete('/calendar/availability/schedules/'.$hours->id.'/dates/2027-02-01?workspace='.$this->workspace->id)->assertSessionHasNoErrors();
        $this->assertSame([], $hours->fresh()->overrides);

        // Another member of the workspace cannot see or change these hours.
        $other = $this->user('Ravi', 'ravi.host@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $other->id, 'role' => 'admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($other)->get($base.'&schedule='.$hours->id)->assertNotFound();
        $this->put('/calendar/availability', ['workspace' => $this->workspace->id, 'schedule' => $hours->id, 'timezone' => 'UTC', 'days' => []])->assertNotFound();
        $this->post('/calendar/availability/schedules/'.$hours->id.'/default?workspace='.$this->workspace->id)->assertNotFound();
    }

    public function test_a_booking_page_is_saved_with_hours_and_can_be_deleted(): void
    {
        $type = $this->eventType();
        $hours = $this->evenings();
        $this->actingAs($this->owner);
        $url = '/calendar/pages?workspace='.$this->workspace->id;
        $form = ['title' => 'Evening calls', 'slug' => 'evening-calls', 'is_active' => 1, 'event_types' => [$type->id], 'schedule_id' => $hours->id];
        $this->post($url, $form)->assertSessionHasNoErrors();
        $page = BookingPage::query()->sole();
        $this->assertSame($hours->id, $page->schedule_id);
        $this->get($url)->assertOk()->assertSee('Hours: Evenings');

        // Hours of another workspace are refused; an empty choice goes back to the meeting types' hours.
        $elsewhere = $this->scheduleFor($this->owner, $this->workspaceFor($this->owner, 'Second', 5));
        $this->put('/calendar/pages/'.$page->id, ['schedule_id' => $elsewhere->id] + $form)->assertSessionHasErrors('schedule_id');
        $this->put('/calendar/pages/'.$page->id, ['schedule_id' => ''] + $form)->assertSessionHasNoErrors();
        $this->assertNull($page->fresh()->schedule_id);

        $attendee = app(BookingService::class)->book($type, $page->fresh(), self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $stranger = $this->user('Mia', 'mia@example.test');
        $this->actingAs($stranger)->delete('/calendar/pages/'.$page->id)->assertNotFound();
        $this->actingAs($this->owner)->delete('/calendar/pages/'.$page->id)->assertSessionHasNoErrors();
        $this->get('/book/evening-calls')->assertNotFound();
        // The meeting and the visitor's link outlive the page.
        $this->assertNull($attendee->booking->fresh()->booking_page_id);
        $this->get('/booking/'.$attendee->manage_key)->assertOk();
    }

    public function test_the_month_view_shows_meetings_on_the_viewers_dates(): void
    {
        $type = $this->eventType(['title' => 'Late call', 'schedule_id' => $this->evenings(['weekly' => ['wed' => [['start' => '00:00', 'end' => '02:00']]]])->id]);
        $page = $this->page('late', [$type]);
        // Wednesday 00:00 in India is still Tuesday evening in UTC.
        app(BookingService::class)->book($type, $page, self::ts('2027-01-05T18:30:00Z'), 60, $this->person(), (string) Str::uuid());
        Holiday::create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'day' => '2027-01-14', 'name' => 'Pongal', 'is_enabled' => true]);
        $this->actingAs($this->owner);
        $html = $this->get('/calendar?view=month&workspace='.$this->workspace->id)->assertOk()->assertSee('January 2027')->assertSee('Day off: Pongal')->getContent();
        $wednesday = Str::between($html, 'Wed 6 Jan', 'Thu 7 Jan');
        $this->assertStringContainsString('00:00', $wednesday);
        $this->assertStringContainsString('Ravi', $wednesday);
        $this->assertStringNotContainsString('Ravi', Str::between($html, 'Tue 5 Jan', 'Wed 6 Jan'));
        $this->get('/calendar?view=month&month=2027-03&workspace='.$this->workspace->id)->assertOk()->assertSee('March 2027')->assertDontSee('Ravi');
        $this->get('/calendar?view=month&month=next')->assertSessionHasErrors('month');
    }
}
