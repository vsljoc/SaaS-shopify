<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\Schedule;
use App\Models\Tenant;
use App\Services\Ai\BusinessHours;
use App\Services\Ai\WidgetDeployments;
use App\Services\Calendar\BookingService;
use App\Services\SiteConnections;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Booking pages and chatbots on the owner's own sites, and chatbots with several hours. */
final class SiteConnectionsTest extends CalendarTestCase
{
    private SiteConnections $connections;

    private Tenant $kora;

    private BookingPage $page;

    private string $assistant;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['ai_widget.enabled' => true, 'app.url' => 'http://localhost']);
        $this->connections = app(SiteConnections::class);
        $this->kora = $this->site($this->owner, 'Kora');
        $this->page = $this->page('asha', 'Book Asha');
        $this->assistant = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $this->assistant, 'workspace_id' => $this->workspace->id, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $this->owner->id,
            'active' => true, 'active_release_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $this->workspace->id)->value('plan_id');
        foreach (['ai.deployments' => 3, 'ai.storefront_chatbot' => 1, 'ai.assistants' => 3] as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        $this->actingAs($this->owner);
    }

    /** A site's own address; local ones keep the port the app runs on. */
    private function address(string $slug): string
    {
        return str_replace('kora.', $slug.'.', rtrim($this->kora->publicUrl(), '/'));
    }

    private function page(string $slug, string $title): BookingPage
    {
        $page = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => $slug, 'title' => $title]);
        $page->eventTypes()->sync([$this->eventType()->id => ['position' => 0]]);

        return $page;
    }

    private function chatData(array $over = []): array
    {
        return array_replace(['name' => 'Kora chat', 'site' => $this->kora->id, 'greeting' => 'Hi', 'theme' => 'teal', 'position' => 'right', 'daily_limit' => '10', 'monthly_limit' => '100', 'consent' => 1, 'enabled' => 1], $over);
    }

    private function chat(array $over = [], ?string $id = null): object
    {
        $id = app(WidgetDeployments::class)->save($this->owner, $this->assistant, $this->chatData($over), $id);

        return DB::table('ai_deployments')->where('id', $id)->first();
    }

    // ---- Booking pages ----

    public function test_a_page_connected_from_its_own_form_shows_a_button_on_the_site(): void
    {
        $url = '/calendar/pages/'.$this->page->id;
        $form = ['title' => 'Book Asha', 'slug' => 'asha', 'is_active' => 1, 'event_types' => $this->page->eventTypes->pluck('id')->all(), 'sites_shown' => 1];
        $this->get('/calendar/pages?workspace='.$this->workspace->id)->assertOk()->assertSee('Kora')->assertSee('Not on a website yet');
        $this->put($url, $form + ['sites' => [$this->kora->id]])->assertSessionHasNoErrors();
        $this->assertSame(['url' => 'http://localhost/book/asha?site=kora', 'label' => 'Book a time', 'side' => 'left'], $this->connections->widgets($this->kora)['button']);
        $this->get('/calendar/pages?workspace='.$this->workspace->id)->assertSee('On Kora');

        // A second page joins the site without taking the button over.
        $second = $this->page('team', 'Book the team');
        $this->connections->saveForPage($this->owner, $second, [$this->kora->id]);
        $this->assertStringContainsString('/book/asha', $this->connections->widgets($this->kora)['button']['url']);
        $this->assertSame(['asha', 'team'], $this->connections->publicPages($this->kora)->pluck('slug')->all());

        // Saving again keeps the choice; a page that is off is not shown; unticking takes it away.
        $this->put($url, $form + ['sites' => [$this->kora->id]])->assertSessionHasNoErrors();
        $this->page->update(['is_active' => false]);
        $this->assertNull($this->connections->widgets($this->kora)['button']);
        $this->assertSame(['team'], $this->connections->publicPages($this->kora)->pluck('slug')->all());
        $this->put($url, $form)->assertSessionHasNoErrors();
        $this->assertSame([$second->id], DB::table('cal_booking_page_sites')->pluck('booking_page_id')->map(fn ($id) => (int) $id)->all());
    }

    public function test_only_sites_and_pages_the_person_manages_can_be_connected(): void
    {
        $stranger = $this->user('Mia', 'mia@example.test');
        $theirs = $this->site($stranger, 'Lune');
        $form = ['title' => 'Book Asha', 'slug' => 'asha', 'is_active' => 1, 'sites_shown' => 1, 'sites' => [$theirs->id]];
        $this->put('/calendar/pages/'.$this->page->id, ['title' => 'Changed'] + $form)->assertSessionHasErrors('sites');
        $this->assertSame('Book Asha', $this->page->fresh()->title); // All or nothing.
        $this->get('/sites/'.$theirs->id.'/booking-chat')->assertForbidden();
        $this->put('/sites/'.$theirs->id.'/booking-chat', ['pages' => [$this->page->id], 'button_side' => 'left'])->assertForbidden();
        $this->actingAs($stranger)->put('/sites/'.$theirs->id.'/booking-chat', ['pages' => [$this->page->id], 'button_side' => 'left'])->assertSessionHasErrors('pages');
        $this->assertSame(0, DB::table('cal_booking_page_sites')->count());
    }

    public function test_the_site_screen_sets_pages_button_and_place(): void
    {
        $second = $this->page('team', 'Book the team');
        $url = '/sites/'.$this->kora->id.'/booking-chat';
        $this->get($url)->assertOk()->assertSee('Book Asha')->assertDontSee('Asha Consulting')->assertSee('No chatbot on this site');
        $this->put($url, ['pages' => [$this->page->id, $second->id], 'button_page' => $second->id, 'button_label' => 'Reserve', 'button_side' => 'right'])->assertSessionHasNoErrors();
        $this->assertSame(['url' => 'http://localhost/book/team?site=kora', 'label' => 'Reserve', 'side' => 'right'], $this->connections->widgets($this->kora)['button']);
        $this->put($url, ['pages' => [$this->page->id], 'button_page' => $second->id, 'button_side' => 'right'])->assertSessionHasErrors('button_page');
        // The Booking section can stay without the floating button.
        $this->put($url, ['pages' => [$this->page->id], 'button_page' => '', 'button_side' => 'right'])->assertSessionHasNoErrors();
        $this->assertNull($this->connections->widgets($this->kora)['button']);
        $this->assertCount(1, $this->connections->publicPages($this->kora));
        // Deleting the booking page takes it off the site.
        $this->delete('/calendar/pages/'.$this->page->id)->assertSessionHasNoErrors();
        $this->assertCount(0, $this->connections->publicPages($this->kora));
    }

    public function test_the_booking_page_leads_back_to_the_site_the_visitor_came_from(): void
    {
        $this->connections->saveForPage($this->owner, $this->page, [$this->kora->id]);
        $type = $this->page->eventTypes->first();
        $home = 'href="'.$this->address('kora').'/"';
        $this->get('/book/asha')->assertOk()->assertDontSee('Back to Kora');
        $this->get('/book/asha?site=kora')->assertOk()->assertSee('Back to Kora')->assertSee($home, false);
        $this->get('/book/asha')->assertSee('Back to Kora');
        $attendee = app(BookingService::class)->book($type, $this->page, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $this->get('/booking/'.$attendee->manage_key)->assertOk()->assertSee('Back to Kora');

        // Another page, an unknown site or one of somebody else never appears.
        $this->page('team', 'Book the team');
        $this->site($this->user('Mia', 'mia@example.test'), 'Rangrez');
        $this->get('/book/team')->assertDontSee('Back to');
        $this->flushSession();
        foreach (['rangrez', 'nowhere', 'https://evil.example'] as $slug) {
            $this->get('/book/asha?site='.urlencode($slug))->assertOk()->assertDontSee('Back to');
        }
        $this->get('/book/asha?site[]=kora')->assertOk()->assertDontSee('Back to');
        // Another site of the same owner can show the page in a section without being connected.
        $this->site($this->owner, 'Lune');
        $this->get('/book/asha?site=lune')->assertOk()->assertSee('Back to Lune');
    }

    // ---- Chatbots ----

    public function test_a_chatbot_on_an_own_site_needs_no_dns_and_follows_the_site(): void
    {
        $d = $this->chat();
        $this->assertNotNull($d->verified_at);
        $this->assertTrue((bool) $d->enabled);
        $this->assertSame($this->address('kora'), $d->origin);
        $this->assertSame(['id' => $d->id, 'side' => 'right', 'src' => 'http://localhost/widget/v1.js'], $this->connections->widgets($this->kora)['chat']);

        $service = app(WidgetDeployments::class);
        $this->assertSame($this->address('kora'), $service->available($d->id, $this->address('kora'))->origin);
        $this->assertSame('https://kora.localhost', $service->available($d->id, 'https://kora.localhost')->origin);
        $this->get('/widget/'.$d->id.'?origin='.urlencode($this->address('kora')))->assertOk()->assertHeader('Content-Security-Policy');
        $this->assertRefused(fn () => $service->available($d->id, 'https://evil.example'));

        // A new address keeps working by itself; a site that is not live has no chatbot.
        DB::table('tenants')->where('id', $this->kora->id)->update(['platform_host' => 'kora-studio.localhost']);
        $this->assertSame($this->address('kora-studio'), $service->available($d->id, $this->address('kora-studio'))->origin);
        $this->assertRefused(fn () => $service->available($d->id, $this->address('kora')));
        DB::table('tenants')->where('id', $this->kora->id)->update(['status' => 'suspended']);
        $this->assertRefused(fn () => $service->available($d->id, $this->address('kora-studio')));
    }

    private function assertRefused(callable $call): void
    {
        try {
            $call();
            $this->fail('This origin must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_a_site_has_one_chatbot_of_someone_who_manages_it(): void
    {
        $first = $this->chat();
        foreach ([['site' => $this->kora->id], ['site' => $this->site($this->user('Mia', 'mia@example.test'), 'Lune')->id], ['site' => (string) Str::uuid()]] as $over) {
            try {
                $this->chat($over + ['name' => 'Second']);
                $this->fail('This site must be refused.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('site', $e->errors());
            }
        }
        $this->assertSame(1, DB::table('ai_deployments')->count());
        // Saving the first again keeps its site, also when the form does not send one.
        $data = $this->chatData(['name' => 'Renamed']);
        unset($data['site']);
        app(WidgetDeployments::class)->save($this->owner, $this->assistant, $data, $first->id);
        $this->assertSame([$this->kora->id, 'Renamed'], array_values((array) DB::table('ai_deployments')->where('id', $first->id)->first(['tenant_id', 'name'])));
    }

    public function test_leaving_the_own_site_needs_a_new_proof_of_ownership(): void
    {
        $d = $this->chat();
        $url = '/ai/assistants/'.$this->assistant.'/deployments/'.$d->id;
        $this->put($url, $this->chatData(['site' => '', 'origin' => 'https://kora.example', 'enabled' => 0]))->assertSessionHasNoErrors();
        $after = DB::table('ai_deployments')->where('id', $d->id)->first();
        $this->assertNull($after->tenant_id);
        $this->assertNull($after->verified_at);
        $this->put($url, $this->chatData(['site' => '', 'origin' => '']))->assertSessionHasErrors('origin');

        // Taking it off from the site's side pauses it, and the site can take another one.
        $this->chat([], $d->id);
        $this->get('/sites/'.$this->kora->id.'/booking-chat')->assertOk()->assertSee('Kora chat')->assertSee('On the site');
        $this->delete('/sites/'.$this->kora->id.'/booking-chat/chat')->assertSessionHasNoErrors();
        $after = DB::table('ai_deployments')->where('id', $d->id)->first();
        $this->assertSame([null, null, 0], [$after->tenant_id, $after->verified_at, (int) $after->enabled]);
        $this->assertNull($this->connections->widgets($this->kora)['chat']);
        $this->chat(['name' => 'Second']);
    }

    public function test_a_paused_suspended_or_unpublished_chatbot_does_not_show(): void
    {
        $d = $this->chat();
        foreach ([['ai_deployments', $d->id, ['enabled' => false], ['enabled' => true]], ['ai_assistants', $this->assistant, ['active' => false], ['active' => true]],
            ['ai_assistants', $this->assistant, ['suspended' => true], ['suspended' => false]], ['ai_assistants', $this->assistant, ['active_release_id' => null], ['active_release_id' => (string) Str::uuid()]]] as [$table, $id, $off, $on]) {
            DB::table($table)->where('id', $id)->update($off);
            $this->assertNull($this->connections->widgets($this->kora)['chat'], json_encode($off));
            DB::table($table)->where('id', $id)->update($on);
            $this->assertNotNull($this->connections->widgets($this->kora)['chat']);
        }
        config(['ai_widget.enabled' => false]);
        $this->assertNull($this->connections->widgets($this->kora)['chat']);
    }

    public function test_the_chatbot_screen_offers_own_sites_and_saved_hours(): void
    {
        $this->chat();
        $url = '/ai/assistants/'.$this->assistant.'/deployments';
        $this->get($url)->assertOk()->assertSeeText('On your site Kora')->assertSee('Nothing to copy')->assertSee('Calendar: Working hours')
            ->assertSee('hours[mon][ranges][0][from]', false);
    }

    // ---- Chatbot hours ----

    public function test_a_chatbot_day_can_have_several_ranges(): void
    {
        $days = ['mon' => ['open' => 1, 'ranges' => [['from' => '14:00', 'to' => '18:00'], ['from' => '09:00', 'to' => '13:00'], ['from' => '', 'to' => '']]],
            'tue' => ['open' => 1, 'ranges' => [['from' => '09:00', 'to' => '18:00']]], 'fri' => ['open' => 1, 'ranges' => [['from' => '10:00', 'to' => '12:00'], ['from' => '22:00', 'to' => '02:00']]]];
        $d = $this->chat(['hours_enabled' => 1, 'timezone' => 'Asia/Kolkata', 'hours' => $days]);
        $this->assertSame(['mon' => [['09:00', '13:00'], ['14:00', '18:00']], 'tue' => ['09:00', '18:00'], 'fri' => [['10:00', '12:00'], ['22:00', '02:00']]], json_decode($d->hours, true));
        $h = BusinessHours::for($d);
        $at = fn (string $ist) => CarbonImmutable::parse($ist, 'Asia/Kolkata');
        $this->assertTrue($h->open($at('2027-01-04 12:59')));
        $this->assertFalse($h->open($at('2027-01-04 13:00')));
        $this->assertTrue($h->open($at('2027-01-04 14:00')));
        $this->assertTrue($h->open($at('2027-01-09 01:59'))); // Friday's late range, on Saturday.
        $this->assertFalse($h->open($at('2027-01-09 02:00')));
        $this->assertSame('Mon 09:00–13:00 and 14:00–18:00, Tue 09:00–18:00, Fri 10:00–12:00 and 22:00–02:00 (Asia/Kolkata)', $h->summary());

        foreach ([[['from' => '09:00', 'to' => '13:00'], ['from' => '12:00', 'to' => '15:00']], [['from' => '20:00', 'to' => '02:00'], ['from' => '23:00', 'to' => '23:30']], [['from' => '09:00', 'to' => '']], [['from' => '', 'to' => '']]] as $bad) {
            try {
                BusinessHours::fromInput(true, ['mon' => ['open' => 1, 'ranges' => $bad]]);
                $this->fail('These hours must be refused: '.json_encode($bad));
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('hours', $e->errors());
            }
        }
    }

    public function test_a_chatbot_follows_saved_calendar_hours_and_their_special_dates(): void
    {
        $hours = Schedule::create(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'name' => 'Desk', 'timezone' => 'Asia/Kolkata',
            'weekly' => ['mon' => [['start' => '09:00', 'end' => '13:00'], ['start' => '14:00', 'end' => '24:00']]], 'overrides' => ['2027-01-11' => ['closed' => true], '2027-01-12' => ['ranges' => [['start' => '10:00', 'end' => '11:00']]]]]);
        $d = $this->chat(['hours_enabled' => 1, 'hours_schedule' => $hours->id, 'timezone' => 'UTC', 'hours' => []]);
        $h = BusinessHours::for($d);
        $at = fn (string $ist) => CarbonImmutable::parse($ist, 'Asia/Kolkata');
        $this->assertTrue($h->open($at('2027-01-04 23:59')));
        $this->assertFalse($h->open($at('2027-01-05 00:00')));
        $this->assertFalse($h->open($at('2027-01-11 10:00')));
        $this->assertTrue($h->open($at('2027-01-12 10:30')));
        $this->assertSame('Mon 09:00–13:00 and 14:00–24:00 (Asia/Kolkata)', $h->summary($at('2027-01-04 10:00')));
        $this->assertSame('Mon 09:00–13:00 and 14:00–24:00, closed today (Asia/Kolkata)', $h->summary($at('2027-01-11 10:00')));
        $this->assertSame('Mon 09:00–13:00 and 14:00–24:00, today 10:00–11:00 (Asia/Kolkata)', $h->summary($at('2027-01-12 08:00')));

        // Changing the calendar hours changes the chatbot; hours it uses cannot be deleted.
        $hours->update(['weekly' => ['tue' => [['start' => '09:00', 'end' => '10:00']]]]);
        $this->assertFalse(BusinessHours::for($d)->open($at('2027-01-04 10:00')));
        $this->delete('/calendar/availability/schedules/'.$hours->id.'?workspace='.$this->workspace->id)->assertSessionHasErrors('schedule');
        // Hours of another workspace are refused, and switching the hours off means always open again.
        $elsewhere = $this->scheduleFor($this->owner, $this->workspaceFor($this->owner, 'Second', 5));
        try {
            $this->chat(['hours_enabled' => 1, 'hours_schedule' => $elsewhere->id], $d->id);
            $this->fail('Hours of another workspace must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('hours', $e->errors());
        }
        $d = $this->chat(['hours_enabled' => 0, 'hours_schedule' => $hours->id], $d->id);
        $this->assertNull($d->schedule_id);
        $this->assertTrue(BusinessHours::for($d)->open($at('2027-01-04 03:00')));
    }
}
