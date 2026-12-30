<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\SendCalendarBookingNotice;
use App\Mail\CalendarBookingMail;
use App\Models\Calendar\Booking;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\Contact;
use App\Models\Calendar\EventType;
use App\Models\User;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\CalendarException;
use App\Services\Calendar\Insights;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** What the team does itself: questions, finding, booking for a guest, moving, handing over, and tidying up. */
final class CalendarDeskTest extends CalendarTestCase
{
    private BookingService $bookings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->bookings = app(BookingService::class);
    }

    private function page(array $types, array $over = []): BookingPage
    {
        $page = BookingPage::create($over + ['workspace_id' => $this->workspace->id, 'slug' => 'asha', 'title' => 'Book Asha']);
        $page->eventTypes()->sync(collect($types)->mapWithKeys(fn ($t) => [$t->id => ['position' => 0]])->all());

        return $page;
    }

    private function book(EventType $type, string $start = self::TUESDAY_0900_IST, ?array $person = null): Booking
    {
        return $this->bookings->book($type, null, self::ts($start), $type->defaultDuration(), $person ?? $this->person(), (string) Str::uuid())->booking;
    }

    private function member(string $name, string $email, string $role = 'member'): User
    {
        $user = $this->user($name, $email);
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
        $this->scheduleFor($user, $this->workspace);

        return $user;
    }

    private function typeForm(array $over = []): array
    {
        return $over + ['workspace' => $this->workspace->id, 'title' => 'Strategy call', 'kind' => 'one_on_one', 'durations' => '60', 'location' => 'phone', 'min_notice_minutes' => 0,
            'max_advance_days' => 60, 'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 3, 'hosts' => [$this->owner->id], 'is_active' => 1];
    }

    // ---- Own questions --------------------------------------------------------------------------

    public function test_own_questions_are_asked_checked_saved_and_emailed_to_the_host(): void
    {
        $this->actingAs($this->owner);
        $this->post('/calendar/types', $this->typeForm(['questions' => [['label' => 'Topic', 'type' => 'choice', 'options' => 'Tax']]]))->assertSessionHasErrors('questions.0.options');
        session()->forget('errors');
        $this->post('/calendar/types', $this->typeForm(['questions' => [['label' => 'Topic', 'type' => 'text'], ['label' => 'topic', 'type' => 'text']]]))->assertSessionHasErrors('questions.1.label');
        session()->forget('errors');
        $this->post('/calendar/types', $this->typeForm(['questions' => [
            ['label' => 'Topic', 'type' => 'choice', 'options' => 'Tax, Audit', 'required' => 1], ['label' => '', 'type' => 'text'], ['label' => 'First visit?', 'type' => 'yes_no'], ['label' => 'Company', 'type' => 'text'],
        ]]))->assertSessionHasNoErrors();
        $type = EventType::sole();
        $this->assertSame(['q1', 'q2', 'q3'], array_column($type->questions, 'id'));
        $this->page([$type]);

        $url = '/book/asha/'.$type->slug;
        $this->get($url.'?tz=Asia/Kolkata&start='.self::TUESDAY_0900_IST)->assertOk()->assertSee('Topic')->assertSee('<option value="Audit"', false)->assertSee('First visit?')->assertSee('With Asha');
        $form = ['start' => self::TUESDAY_0900_IST, 'duration' => 60, 'tz' => 'Asia/Kolkata', 'name' => 'Ravi', 'email' => 'ravi@example.test', 'request_id' => (string) Str::uuid()];
        $this->post($url, $form)->assertSessionHasErrors(['answers.q1' => 'Please answer "Topic".']);
        session()->forget('errors');
        $this->post($url, $form + ['answers' => ['q1' => 'Crypto']])->assertSessionHasErrors('answers.q1');
        session()->forget('errors');
        $this->assertSame(0, Booking::count());
        Mail::fake();
        $this->post($url, $form + ['answers' => ['q1' => 'Audit', 'q3' => '<b>Acme</b>', 'q9' => 'ignored'], 'notes' => 'See you'])->assertSessionHasNoErrors();
        $this->assertSame(['Topic' => 'Audit', 'Company' => '<b>Acme</b>', 'notes' => 'See you'], BookingAttendee::sole()->answers);
        Mail::assertSent(CalendarBookingMail::class, fn ($m) => $m->recipient === 'host' && str_contains($h = $m->render(), 'Topic: Audit') && str_contains($h, '&lt;b&gt;Acme') && str_contains($h, 'Notes: See you'));

        // Later changes to the question leave the answer readable.
        $this->put('/calendar/types/'.$type->id, $this->typeForm(['questions' => [['label' => 'Subject', 'type' => 'text']]]))->assertSessionHasNoErrors();
        $this->get('/calendar/bookings/'.Booking::sole()->id)->assertOk()->assertSee('Topic:')->assertSee('Audit');
        // A form without questions keeps them; the API and old clients never wipe them.
        $this->put('/calendar/types/'.$type->id, $this->typeForm())->assertSessionHasNoErrors();
        $this->assertSame('Subject', $type->fresh()->questions[0]['label']);
    }

    // ---- Finding --------------------------------------------------------------------------------

    public function test_bookings_can_be_searched_and_filtered_and_members_only_find_their_own(): void
    {
        Queue::fake();
        $meera = $this->member('Meera', 'meera@example.test');
        $call = $this->eventType(['title' => 'Intro call']);
        $demo = $this->eventType(['title' => 'Product demo'], [$meera]);
        $this->book($call);
        $this->book($demo, self::TUESDAY_0900_IST, $this->person('kiran_100%@example.test', 'Kiran Rao'));

        $this->actingAs($this->owner);
        $find = fn (string $q) => $this->get('/calendar?workspace='.$this->workspace->id.'&'.$q)->assertOk();
        $find('q=kiran+DEMO')->assertSee('Kiran Rao')->assertDontSee('ravi@example.test');
        $find('q=100%25')->assertSee('Kiran Rao')->assertDontSee('ravi@example.test');
        $find('q=nobody')->assertSee('No meeting matches here');
        $find('type='.$call->id)->assertSee('ravi@example.test')->assertDontSee('Kiran Rao');
        $find('host='.$meera->id)->assertSee('Kiran Rao')->assertDontSee('ravi@example.test');
        $find('view=month&month=2027-01&q=kiran')->assertSee('Kiran Rao')->assertDontSee('Ravi');

        $this->actingAs($meera);
        $find('q=ravi')->assertDontSee('ravi@example.test');
        $find('')->assertSee('Kiran Rao')->assertDontSee('Book for a guest');
    }

    public function test_times_nobody_paid_for_are_listed_with_the_cancelled_ones(): void
    {
        Queue::fake();
        $booking = $this->book($this->eventType());
        $booking->update(['status' => Booking::EXPIRED]);
        $this->actingAs($this->owner)->get('/calendar?view=cancelled')->assertOk()->assertSee('Not paid in time')->assertSee('ravi@example.test');
    }

    // ---- Booking for a guest --------------------------------------------------------------------

    public function test_the_owner_books_for_a_guest_without_notice_approval_or_limits(): void
    {
        Queue::fake();
        // Wednesday notice, one a day, approval needed: none of it applies to the owner.
        $type = $this->eventType(['min_notice_minutes' => 43200, 'max_per_day' => 1, 'requires_approval' => true, 'questions' => [['id' => 'q1', 'label' => 'Topic', 'type' => 'text', 'options' => [], 'required' => true]]]);
        $this->actingAs($this->owner);
        $this->get('/calendar/new?type='.$type->id)->assertOk()->assertSee('09:00');
        $this->get('/calendar/new?type='.$type->id.'&start='.self::TUESDAY_0900_IST)->assertOk()->assertSee('Book and email the guest')->assertSee('Topic');
        $form = ['workspace' => $this->workspace->id, 'type' => $type->id, 'duration' => 60, 'start' => self::TUESDAY_0900_IST, 'tz' => 'Asia/Kolkata', 'name' => 'Ravi', 'email' => 'Ravi@Example.test', 'request_id' => (string) Str::uuid()];
        $this->post('/calendar/new', $form)->assertRedirect(route('calendar.bookings.show', Booking::sole()->id));
        $booking = Booking::sole();
        $this->assertSame(['confirmed', 'manual', 'ravi@example.test'], [$booking->status, $booking->source, $booking->attendees->sole()->email]);
        $this->assertSame('user:'.$this->owner->id, $booking->history()->sole()->actor);
        Queue::assertPushed(SendCalendarBookingNotice::class, 2);
        $this->get('/calendar/bookings/'.$booking->id)->assertOk()->assertSee('Your team');

        // The same time again is refused, and so is a time outside the working hours.
        $this->post('/calendar/new', ['request_id' => (string) Str::uuid(), 'email' => 'kiran@example.test'] + $form)->assertSessionHasErrors('start');
        $this->post('/calendar/new', ['request_id' => (string) Str::uuid(), 'start' => '2027-01-05T20:30:00Z'] + $form)->assertSessionHasErrors('start');
        // A second meeting that day passes the daily limit; a visitor's would not.
        session()->forget('errors');
        $this->post('/calendar/new', ['request_id' => (string) Str::uuid(), 'start' => '2027-01-05T05:30:00Z'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(2, Booking::count());
    }

    public function test_only_the_workspace_team_that_manages_it_can_book_or_see_contacts(): void
    {
        $type = $this->eventType();
        $meera = $this->member('Meera', 'meera@example.test');
        $contact = Contact::create(['workspace_id' => $this->workspace->id, 'email' => 'ravi@example.test', 'name' => 'Ravi']);
        $stranger = $this->user('Zed', 'zed@example.test');
        $this->workspaceFor($stranger, 'Other', 5);
        foreach ([[$meera, 403], [$stranger, 404]] as [$user, $status]) {
            $this->actingAs($user);
            $this->get('/calendar/new?workspace='.$this->workspace->id)->assertStatus($status);
            $this->post('/calendar/new', ['workspace' => $this->workspace->id, 'type' => $type->id])->assertStatus($status);
            $this->get('/calendar/contacts?workspace='.$this->workspace->id)->assertStatus($status);
            $this->get('/calendar/contacts/export?workspace='.$this->workspace->id)->assertStatus($status);
            $this->get('/calendar/contacts/'.$contact->id)->assertStatus($status);
            $this->put('/calendar/contacts/'.$contact->id, ['name' => 'X'])->assertStatus($status);
            $this->delete('/calendar/contacts/'.$contact->id)->assertStatus($status);
            $this->delete('/calendar/types/'.$type->id)->assertStatus($status);
        }
        $this->assertSame('Ravi', $contact->fresh()->name);
    }

    // ---- Moving and handing over ------------------------------------------------------------------

    public function test_the_host_moves_a_meeting_from_the_booking_screen(): void
    {
        $type = $this->eventType(['min_notice_minutes' => 43200, 'max_reschedules' => 0]);
        $booking = $this->bookings->book($type, null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid(), $this->owner)->booking;
        // The type no longer offers an hour; the booked meeting keeps its length.
        $type->update(['durations' => [30]]);
        $this->actingAs($this->owner);
        $this->get('/calendar/bookings/'.$booking->id)->assertOk()->assertSee('Move to another time');
        $this->get('/calendar/bookings/'.$booking->id.'/move?start=2027-01-05T06:30:00Z')->assertOk()->assertSee('Move and email the guest');
        Mail::fake();
        $this->post('/calendar/bookings/'.$booking->id.'/move', ['start' => '2027-01-05T06:30:00Z'])->assertRedirect(route('calendar.bookings.show', $booking->id));
        $this->assertSame(['2027-01-05T06:30:00Z', 60], [$booking->fresh()->starts_at->toIso8601ZuluString(), $booking->fresh()->minutes()]);
        Mail::assertSent(CalendarBookingMail::class, 2);
        $this->post('/calendar/bookings/'.$booking->id.'/move', ['start' => '2027-01-05T21:30:00Z'])->assertSessionHasErrors('booking');
    }

    public function test_a_meeting_is_handed_to_someone_else_who_is_free(): void
    {
        $meera = $this->member('Meera', 'meera@example.test');
        $type = $this->eventType(['location' => 'built_in_video', 'location_details' => null]);
        $booking = $this->book($type);
        $key = $booking->host_join_key;
        $guestKey = $booking->attendees->sole()->join_key;
        $busy = $this->eventType(['title' => 'Busy'], [$meera]);
        $other = $this->book($busy, self::TUESDAY_0900_IST, $this->person('kiran@example.test'));

        $this->actingAs($this->owner);
        $hand = fn (int $to) => $this->post('/calendar/bookings/'.$booking->id.'/host', ['host' => $to]);
        $hand($meera->id)->assertSessionHasErrors(['booking' => 'Meera has another meeting or a day off at this time.']);
        $hand($this->user('Zed', 'zed@example.test')->id)->assertSessionHasErrors('host');
        $this->bookings->cancelByHost($other, $this->owner, null);
        session()->forget('errors');
        Mail::fake();
        $hand($meera->id)->assertSessionHasNoErrors();
        $booking->refresh();
        $this->assertSame((int) $meera->id, $booking->host_id);
        // The old host's meeting link stops working; the guest's stays.
        $this->assertNotSame($key, $booking->host_join_key);
        $this->assertSame($guestKey, $booking->attendees()->sole()->join_key);
        Mail::assertSent(CalendarBookingMail::class, 3);
        Mail::assertSent(CalendarBookingMail::class, fn ($m) => $m->hasTo('asha@example.test') && $m->kind === 'unassigned' && str_contains($h = $m->render(), 'now hosted by Meera') && ! str_contains($h, $booking->host_join_key));
        Mail::assertSent(CalendarBookingMail::class, fn ($m) => $m->hasTo('meera@example.test') && $m->kind === 'reassigned' && str_contains($m->render(), $booking->host_join_key));
        Mail::assertSent(CalendarBookingMail::class, fn ($m) => $m->hasTo('ravi@example.test') && str_contains($m->render(), 'Meera now hosts'));

        // The new host does not host this type otherwise, and can still move the meeting; so can the guest.
        $this->actingAs($meera)->get('/calendar/bookings/'.$booking->id.'/move')->assertOk()->assertSee('10:00');
        $this->get('/booking/'.$booking->attendees()->sole()->manage_key.'/reschedule')->assertOk()->assertSee('with Meera');
        // Members cannot hand meetings over.
        $this->post('/calendar/bookings/'.$booking->id.'/host', ['host' => $this->owner->id])->assertForbidden();
    }

    // ---- Requests nobody answered, and outcomes ---------------------------------------------------

    public function test_a_request_nobody_answered_ends_when_its_time_comes(): void
    {
        $booking = $this->book($this->eventType(['requires_approval' => true]));
        $this->assertSame(Booking::PENDING, $booking->status);
        $this->artisan('calendar:settle')->assertSuccessful();
        $this->assertSame(Booking::PENDING, $booking->fresh()->status);

        Carbon::setTestNow(Carbon::parse('2027-01-05 03:31:00', 'UTC'));
        $this->actingAs($this->owner)->post('/calendar/bookings/'.$booking->id.'/approve')->assertSessionHasErrors('booking');
        $this->assertSame(Booking::PENDING, $booking->fresh()->status);
        Mail::fake();
        $this->artisan('calendar:settle')->assertSuccessful();
        $this->assertSame([Booking::CANCELLED, 'system'], [$booking->fresh()->status, $booking->fresh()->cancelled_by]);
        Mail::assertSent(CalendarBookingMail::class, fn ($m) => $m->hasTo('ravi@example.test') && $m->kind === 'declined' && str_contains($m->render(), 'was not answered before'));
        $this->artisan('calendar:settle');
        Mail::assertSentCount(1);
        $this->get('/calendar/bookings/'.$booking->id)->assertOk()->assertSee('Not answered in time');
    }

    public function test_meetings_nobody_marked_complete_after_a_day_and_any_outcome_can_be_corrected(): void
    {
        Queue::fake();
        $booking = $this->book($this->eventType());
        $old = $this->book($this->eventType(), '2027-01-05T06:30:00Z');
        $old->update(['starts_at' => '2026-12-01 03:30:00', 'ends_at' => '2026-12-01 04:30:00']);
        $video = $this->book($this->eventType(['location' => 'built_in_video']), '2027-01-05T08:30:00Z');

        Carbon::setTestNow(Carbon::parse('2027-01-05 12:00:00', 'UTC'));
        $this->artisan('calendar:settle');
        $this->assertSame(Booking::CONFIRMED, $booking->fresh()->status);
        $report = app(Insights::class)->report($this->workspace->id, 'all', 'type')['totals'];
        $this->assertSame([3, 0, 3], [$report['booked'], $report['upcoming'], $report['unmarked']]);

        Carbon::setTestNow(Carbon::parse('2027-01-06 05:00:00', 'UTC'));
        $this->artisan('calendar:settle');
        // Long ago stays as it was, and a video meeting is settled from who joined.
        $this->assertSame(['completed', 'confirmed', 'confirmed'], [$booking->fresh()->status, $old->fresh()->status, $video->fresh()->status]);

        $this->actingAs($this->owner);
        $this->get('/calendar/bookings/'.$booking->id)->assertOk()->assertSee('Guest did not show up');
        $this->post('/calendar/bookings/'.$booking->id.'/outcome', ['status' => 'no_show'])->assertSessionHasNoErrors();
        $this->assertSame('no_show', $booking->fresh()->status);
        $this->post('/calendar/bookings/'.$booking->id.'/outcome', ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame('completed', $booking->fresh()->status);
        $this->bookings->cancelByHost($later = $this->book($this->eventType(), '2027-01-07T03:30:00Z'), $this->owner, null);
        $this->expectException(CalendarException::class);
        $this->bookings->markOutcome($later, $this->owner, 'completed');
    }

    public function test_a_reminder_a_week_ahead_goes_once(): void
    {
        $type = $this->eventType(['reminders' => [10080, 30]]);
        $this->book($type, '2027-01-19T03:30:00Z');
        Mail::fake();
        $at = function (string $time): void {
            Carbon::setTestNow(Carbon::parse($time, 'UTC'));
            $this->artisan('calendar:reminders');
        };
        $at('2027-01-12 03:29:00');
        Mail::assertNothingSent();
        $at('2027-01-12 03:30:00');
        $at('2027-01-12 03:31:00');
        Mail::assertSentCount(1);
        $at('2027-01-18 03:30:00'); // 24 hours: not chosen
        Mail::assertSentCount(1);
        $at('2027-01-19 03:00:00');
        Mail::assertSentCount(2);
    }

    // ---- Contacts ---------------------------------------------------------------------------------

    public function test_contacts_are_listed_edited_exported_safely_and_deleted_without_their_meetings(): void
    {
        Queue::fake();
        $type = $this->eventType();
        $this->book($type);
        $this->book($type, '2027-01-05T06:30:00Z');
        $this->book($type, '2027-01-05T08:30:00Z', $this->person('eve@example.test', '=HYPERLINK("x")'));
        $contact = Contact::query()->where('email', 'ravi@example.test')->sole();
        $this->actingAs($this->owner);
        $this->get('/calendar/contacts')->assertOk()->assertSee('ravi@example.test')->assertSee('2 meetings')->assertSee('eve@example.test');
        $this->get('/calendar/contacts?q=ravi')->assertOk()->assertDontSee('eve@example.test');
        $this->get('/calendar/contacts/'.$contact->id)->assertOk()->assertSee('Intro call')->assertSee('Book a meeting');
        $this->put('/calendar/contacts/'.$contact->id, ['name' => 'Ravi Kumar', 'phone' => '+91 98765 43210', 'notes' => 'Prefers mornings'])->assertSessionHasNoErrors();
        $this->put('/calendar/contacts/'.$contact->id, ['name' => 'Ravi Kumar', 'phone' => 'call me'])->assertSessionHasErrors('phone');
        $csv = $this->get('/calendar/contacts/export')->assertOk()->streamedContent();
        $this->assertStringContainsString('"Ravi Kumar",ravi@example.test,"\'+91 98765 43210",2,"Prefers mornings"', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->get('/calendar/new?contact='.$contact->id.'&start=2027-01-05T10:30:00Z')->assertOk()->assertSee('value="Ravi Kumar"', false);

        $this->delete('/calendar/contacts/'.$contact->id)->assertRedirect();
        $this->assertSame([3, 'Ravi'], [Booking::count(), BookingAttendee::query()->orderBy('id')->first()->name]);
        $this->get('/calendar/bookings/'.Booking::query()->orderBy('id')->value('id'))->assertOk()->assertSee('Ravi');
    }

    // ---- Meeting types and pages --------------------------------------------------------------------

    public function test_deleting_a_meeting_type_never_loses_meetings(): void
    {
        Queue::fake();
        $this->actingAs($this->owner);
        $unused = $this->eventType();
        $this->delete('/calendar/types/'.$unused->id)->assertRedirect(route('calendar.event-types.index', ['workspace' => $this->workspace->id]));
        $this->assertNull($unused->fresh());

        $type = $this->eventType(['slug' => 'intro', 'title' => 'Old call']);
        $page = $this->page([$type]);
        $booking = $this->book($type);
        $this->delete('/calendar/types/'.$type->id)->assertSessionHasErrors('type');
        $this->assertNull($type->fresh()->archived_at);

        Carbon::setTestNow(Carbon::parse('2027-01-06 00:00:00', 'UTC'));
        session()->forget('errors');
        $this->delete('/calendar/types/'.$type->id)->assertSessionHasNoErrors();
        $this->assertNotNull($type->fresh()->archived_at);
        $this->get('/book/asha/intro')->assertNotFound();
        $this->get('/calendar/types')->assertOk()->assertDontSee('Old call');
        $this->get('/calendar/types/'.$type->id)->assertNotFound();
        $this->get('/calendar/pages')->assertOk()->assertDontSee('Old call');
        $this->assertSame(0, $page->eventTypes()->count());
        $this->get('/calendar/bookings/'.$booking->id)->assertOk()->assertSee('Old call');
        // The link name is free again.
        $this->post('/calendar/types', $this->typeForm(['title' => 'New call', 'slug' => 'intro']))->assertSessionHasNoErrors();
    }

    public function test_a_booking_page_gets_its_own_colour_and_logo(): void
    {
        Storage::fake('public');
        $type = $this->eventType(['slug' => 'intro']);
        $page = $this->page([$type]);
        $this->actingAs($this->owner);
        $save = fn (array $over) => $this->put('/calendar/pages/'.$page->id, $over + ['title' => 'Book Asha', 'slug' => 'asha', 'event_types' => [$type->id], 'is_active' => 1]);
        $save(['own_colour' => 1, 'accent' => 'red;}'])->assertSessionHasErrors('accent');
        $save(['logo' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')])->assertSessionHasErrors('logo');
        session()->forget('errors');
        $save(['own_colour' => 1, 'accent' => '#FFD400', 'logo' => UploadedFile::fake()->image('logo.png', 900, 300)])->assertSessionHasNoErrors();
        $page->refresh();
        Storage::disk('public')->assertExists($page->logo_path);
        // Yellow buttons get dark text.
        $this->get('/book/asha')->assertOk()->assertSee('--bk-accent:#ffd400;--bk-on:#172b36', false)->assertSee($page->logo_path);
        $this->get('/book/asha/intro')->assertOk()->assertSee('--bk-accent:#ffd400', false);

        $first = $page->logo_path;
        $save(['own_colour' => 0, 'accent' => '#ffd400'])->assertSessionHasNoErrors();
        $this->assertSame([null, $first], [$page->fresh()->accent, $page->fresh()->logo_path]);
        $this->get('/book/asha')->assertOk()->assertDontSee('--bk-accent', false);
        $save(['logo' => UploadedFile::fake()->image('new.jpg', 200, 200)])->assertSessionHasNoErrors();
        Storage::disk('public')->assertMissing($first);
        $second = $page->fresh()->logo_path;
        $save(['remove_logo' => 1])->assertSessionHasNoErrors();
        $this->assertNull($page->fresh()->logo_path);
        Storage::disk('public')->assertMissing($second);
    }
}
