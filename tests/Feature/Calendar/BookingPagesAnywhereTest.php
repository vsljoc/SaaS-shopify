<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Tenant;
use App\Services\Ai\WidgetDeployments;
use App\Services\SiteConnections;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Booking pages in frames on any website, chatbots on booking pages, and links to share. */
final class BookingPagesAnywhereTest extends CalendarTestCase
{
    private BookingPage $page;

    private string $assistant;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['ai_widget.enabled' => true, 'app.url' => 'http://localhost']);
        $this->page = $this->page('asha', 'Book Asha');
        $this->assistant = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $this->assistant, 'workspace_id' => $this->workspace->id, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $this->owner->id,
            'active' => true, 'active_release_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $this->workspace->id)->value('plan_id');
        foreach (['ai.deployments' => 5, 'ai.storefront_chatbot' => 1, 'ai.assistants' => 3] as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        $this->actingAs($this->owner);
    }

    private function page(string $slug, string $title, ?object $workspace = null): BookingPage
    {
        $page = BookingPage::create(['workspace_id' => ($workspace ?? $this->workspace)->id, 'slug' => $slug, 'title' => $title]);
        $workspace || $page->eventTypes()->sync([$this->eventType(['title' => $title.' call'])->id => ['position' => 0]]);

        return $page;
    }

    private function chat(array $over = [], ?string $id = null): object
    {
        $id = app(WidgetDeployments::class)->save($this->owner, $this->assistant, array_replace(['name' => 'Desk chat', 'site' => 'pages', 'greeting' => 'Hi', 'theme' => 'teal', 'position' => 'left',
            'daily_limit' => '10', 'monthly_limit' => '100', 'enabled' => 1, 'on_pages_shown' => 1, 'on_pages' => [$this->page->id]], $over), $id);

        return DB::table('ai_deployments')->where('id', $id)->first();
    }

    private function refused(string $field, callable $call): void
    {
        try {
            $call();
            $this->fail('This must be refused.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    // ---- Frames ----

    public function test_only_the_framed_booking_page_may_stand_on_other_websites(): void
    {
        $type = $this->page->eventTypes->first();
        $this->get('/book/asha')->assertOk()->assertHeader('X-Frame-Options')->assertSee('<h1>Book Asha</h1>', false)->assertSee('Scheduling by');

        $list = $this->get('/book/asha?embed=1')->assertOk()->assertHeaderMissing('X-Frame-Options')->assertHeader('Content-Security-Policy', 'frame-ancestors *');
        $list->assertDontSee('<h1>Book Asha</h1>', false)->assertDontSee('Scheduling by')->assertSee('data-bk-embed', false)->assertSee('/book/asha/'.$type->slug.'?embed=1', false);

        // A time opens the booking page itself in a new tab; other links stay in the frame.
        $times = $this->get('/book/asha/'.$type->slug.'?embed=1&site=kora')->assertOk()->assertHeader('Content-Security-Policy', 'frame-ancestors *')->getContent();
        preg_match_all('/<a [^>]*href="([^"]*start=[^"]*)"[^>]*>/', $times, $m);
        $this->assertNotEmpty($m[0]);
        foreach ($m[0] as $i => $link) {
            $this->assertStringContainsString('target="_blank"', $link);
            $this->assertStringNotContainsString('embed=1', $m[1][$i]);
            $this->assertStringContainsString('site=kora', $m[1][$i]);
        }
        // No details are typed inside the frame, whatever the address says.
        $start = self::TUESDAY_0900_IST;
        $this->get('/book/asha/'.$type->slug.'?start='.$start)->assertOk()->assertSee('name="email"', false)->assertHeader('X-Frame-Options');
        $this->get('/book/asha/'.$type->slug.'?embed=1&start='.$start)->assertOk()->assertDontSee('name="email"', false);
        $this->get('/book/asha?embed=1&site='.urlencode('"><script>'))->assertOk()->assertDontSee('"><script>', false);
    }

    public function test_a_frame_does_not_count_as_a_visit(): void
    {
        $views = fn () => DB::table('cal_page_views')->count();
        $this->get('/book/asha?embed=1')->assertOk();
        $this->assertSame(0, $views());
        $this->get('/book/asha')->assertOk();
        $this->assertSame(1, $views());
    }

    // ---- A section of a site ----

    public function test_a_section_can_show_any_page_of_the_owner_but_never_one_of_somebody_else(): void
    {
        $sites = app(SiteConnections::class);
        $kora = $this->site($this->owner, 'Kora');
        $mia = $this->user('Mia', 'mia@example.test');
        $theirs = $this->page('mia', 'Book Mia', $this->workspaceFor($mia, 'Mia', 5));
        $this->assertSame([['id' => $this->page->id, 'title' => 'Book Asha', 'active' => true]], $sites->sectionPages($this->owner, $kora));
        $this->assertSame([], $sites->sectionPages($mia, $kora)); // A helper sees only what is connected.
        $this->assertCount(0, $sites->publicPages($kora));
        $this->assertSame(['asha'], $sites->publicPages($kora, $this->page->id)->pluck('slug')->all());
        $this->assertCount(0, $sites->publicPages($kora, $theirs->id));
        $this->page->update(['is_active' => false]);
        $this->assertCount(0, $sites->publicPages($kora, $this->page->id));
    }

    // ---- Chatbots on booking pages ----

    public function test_a_chatbot_can_live_on_booking_pages_only(): void
    {
        $d = $this->chat();
        $this->assertSame([null, WidgetDeployments::PAGES_ONLY], [$d->tenant_id, $d->origin]);
        $this->assertNotNull($d->verified_at);
        $this->get('/book/asha')->assertOk()->assertSee('data-chatbot="'.$d->id.'" data-position="left"', false);
        $this->get('/book/asha/'.$this->page->eventTypes->first()->slug)->assertSee('data-chatbot="'.$d->id.'"', false);
        $this->get('/book/asha?embed=1')->assertDontSee('data-chatbot', false);
        $this->page('team', 'Book the team');
        $this->get('/book/team')->assertDontSee('data-chatbot', false);

        $service = app(WidgetDeployments::class);
        $this->assertSame('http://localhost', $service->available($d->id, 'http://localhost')->origin);
        $this->assertOriginRefused($d->id, 'https://evil.example');
        $this->assertOriginRefused($d->id, WidgetDeployments::PAGES_ONLY);
        // Off the page, the platform's own address is no longer enough.
        $this->page->update(['is_active' => false]);
        $this->assertOriginRefused($d->id, 'http://localhost');

        $this->get('/ai/assistants/'.$this->assistant.'/deployments')->assertOk()->assertSee('On your booking page')->assertSee('Only my booking pages')->assertDontSee('Get the script')->assertDontSee('booking-pages</span>', false);
    }

    private function assertOriginRefused(string $id, string $origin): void
    {
        try {
            app(WidgetDeployments::class)->available($id, $origin);
            $this->fail($origin.' must be refused.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_different_pages_have_different_chatbots_and_each_page_has_one(): void
    {
        $team = $this->page('team', 'Book the team');
        $first = $this->chat();
        $this->refused('on_pages', fn () => $this->chat(['name' => 'Second']));
        $this->refused('on_pages', fn () => $this->chat(['name' => 'Second', 'on_pages' => []]));
        $this->refused('on_pages', fn () => $this->chat(['name' => 'Second', 'on_pages' => [$this->page('mia', 'Mia', $this->workspaceFor($this->user('Mia', 'mia@example.test'), 'Mia', 5))->id]]));
        $this->assertSame(1, DB::table('ai_deployments')->count());
        $second = $this->chat(['name' => 'Second', 'on_pages' => [$team->id]]);
        $this->assertSame([$first->id, $second->id], [$this->page->fresh()->chat_deployment_id, $team->fresh()->chat_deployment_id]);

        // A chatbot that is removed leaves the page as it was.
        $this->delete('/ai/assistants/'.$this->assistant.'/deployments/'.$second->id, ['confirm' => 1])->assertSessionHasNoErrors();
        $this->get('/book/team')->assertOk()->assertDontSee('data-chatbot', false);
    }

    public function test_the_booking_page_form_chooses_its_chatbot(): void
    {
        $d = $this->chat(['site' => '', 'origin' => 'https://asha.example', 'enabled' => 0, 'on_pages' => []]);
        $form = ['title' => 'Book Asha', 'slug' => 'asha', 'is_active' => 1, 'event_types' => $this->page->eventTypes->pluck('id')->all()];
        $this->get('/calendar/pages?workspace='.$this->workspace->id)->assertOk()->assertSee('Chatbot on this page')->assertSee('Desk chat (off)');
        $this->put('/calendar/pages/'.$this->page->id, $form + ['chat_deployment_id' => $d->id])->assertSessionHasNoErrors();
        $this->assertSame($d->id, $this->page->fresh()->chat_deployment_id);
        $this->get('/book/asha')->assertDontSee('data-chatbot', false); // Still off.
        DB::table('ai_deployments')->where('id', $d->id)->update(['enabled' => true, 'verified_at' => now()]);
        $this->get('/book/asha')->assertSee('data-chatbot="'.$d->id.'"', false);
        $this->put('/calendar/pages/'.$this->page->id, $form)->assertSessionHasNoErrors(); // Not sent: kept.
        $this->assertSame($d->id, $this->page->fresh()->chat_deployment_id);
        $this->put('/calendar/pages/'.$this->page->id, $form + ['chat_deployment_id' => (string) Str::uuid()])->assertSessionHasErrors('chat_deployment_id');
        $this->put('/calendar/pages/'.$this->page->id, $form + ['chat_deployment_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->page->fresh()->chat_deployment_id);
    }

    public function test_visitors_from_a_site_keep_its_chatbot_on_the_booking_page(): void
    {
        $kora = $this->site($this->owner, 'Kora');
        $d = $this->chat(['site' => $kora->id, 'on_pages' => []]);
        $this->get('/book/asha')->assertDontSee('data-chatbot', false);
        $this->get('/book/asha?site=kora')->assertOk()->assertSee('data-chatbot="'.$d->id.'"', false);
        $this->assertSame('http://localhost', app(WidgetDeployments::class)->available($d->id, 'http://localhost')->origin);
        // The page's own chatbot comes first.
        $own = $this->chat(['name' => 'Own']);
        $this->get('/book/asha?site=kora')->assertSee('data-chatbot="'.$own->id.'"', false)->assertDontSee($d->id);
        Tenant::query()->whereKey($kora->id)->update(['status' => 'suspended']);
        $this->assertOriginRefused($d->id, 'http://localhost');
    }

    // ---- Links to share ----

    public function test_a_private_meeting_gets_a_link_nobody_can_guess(): void
    {
        $save = function (array $over, ?EventType $type = null): EventType {
            $form = $over + ['workspace' => $this->workspace->id, 'title' => 'Board call', 'kind' => 'one_on_one', 'durations' => '30', 'location' => 'phone', 'min_notice_minutes' => 0,
                'max_advance_days' => 60, 'buffer_before' => 0, 'buffer_after' => 0, 'max_reschedules' => 3, 'hosts' => [$this->owner->id], 'is_active' => 1];
            ($type ? $this->put('/calendar/types/'.$type->id, $form) : $this->post('/calendar/types', $form))->assertSessionHasNoErrors();

            return $type?->fresh() ?? EventType::query()->latest('id')->first();
        };
        $private = $save(['is_hidden' => 1]);
        $this->assertMatchesRegularExpression('/^board-call-[a-z0-9]{12}$/', $private->slug);
        $this->assertSame($private->slug, $save(['is_hidden' => 1], $private)->slug); // The link people have keeps working.
        $open = $save(['is_hidden' => 0]);
        $this->assertSame('board-call', $open->slug);
        $this->assertMatchesRegularExpression('/^board-call-[a-z0-9]{12}$/', $save(['is_hidden' => 1], $open)->slug);

        $this->get(route('calendar.event-types.index').'?workspace='.$this->workspace->id)->assertOk()->assertSee('/book/asha/'.$private->slug)->assertSee('Only people you send this link to can book it.')->assertSee('Copy link');
        $this->get('/book/asha')->assertDontSee('Board call');
        $this->get('/book/asha/'.$private->slug)->assertOk()->assertSee('Board call')->assertSee('noindex', false);
    }

    public function test_the_share_panel_has_the_link_and_the_code_for_other_websites(): void
    {
        $this->site($this->owner, 'Kora');
        $this->get('/calendar/pages?workspace='.$this->workspace->id)->assertOk()->assertSee('Share &amp; embed', false)->assertSee('/book/asha" readonly', false)
            ->assertSee('data-page=&quot;asha&quot;', false)->assertSee('data-button="Book a time"', false)->assertSee('Add to Kora')->assertSee('/editor?booking='.$this->page->id, false);
        $this->assertFileExists(public_path('widget/book-v1.js'));
    }
}
