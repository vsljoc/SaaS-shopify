<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Tenant;
use App\Models\User;
use App\Platform\ToolCatalog;
use App\Repositories\PlatformSettingsRepository;
use App\Services\Ai\ChatBooking;
use App\Services\Ai\WidgetDeployments;
use App\Services\Billing\UsageMeter;
use App\Services\Calendar\BookingService;
use App\Services\Calendar\Payments\PaidBookings;
use App\Services\Calendar\Webhooks;
use App\Services\SiteConnections;
use App\Services\ToolSwitches;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Platform → Sidebar & tools: what the platform owner switches off, and what that does to the calendar and chatbots. */
final class ToolSwitchesTest extends CalendarTestCase
{
    private User $admin;

    private EventType $type;

    private BookingPage $page;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['ai_widget.enabled' => true, 'app.url' => 'http://localhost']);
        $this->admin = $this->user('Root', 'root@example.test');
        $this->admin->forceFill(['role' => 'super_admin'])->save();
        $this->type = $this->eventType();
        $this->page = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => 'asha', 'title' => 'Book Asha']);
        $this->page->eventTypes()->sync([$this->type->id => ['position' => 0]]);
    }

    private function off(string ...$keys): void
    {
        app(ToolSwitches::class)->save(ToolCatalog::keys(), array_values(array_diff(ToolCatalog::keys(), $keys)), $this->admin->id);
    }

    private function feature(string $key, int $limit = 5): void
    {
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $this->workspace->id)->value('plan_id');
        DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
    }

    // ---- The screen ----

    /** The switches of Sidebar & tools. Some tools have theirs on another page. @return list<string> */
    private function onThePage(): array
    {
        return array_keys(array_filter(ToolCatalog::all(), fn (array $tool): bool => ! isset($tool['at'])));
    }

    public function test_only_the_platform_owner_opens_and_saves_the_switches(): void
    {
        $all = $this->onThePage();
        $this->get('/platform/tools')->assertRedirect();
        $this->actingAs($this->owner)->get('/platform/tools')->assertForbidden();
        $this->put('/platform/tools', ['shown' => $all])->assertForbidden();
        $this->assertSame([], app(PlatformSettingsRepository::class)->read('tools'));

        $this->actingAs($this->admin)->get('/platform/tools')->assertOk()->assertSee('Calendar &amp; bookings', false)->assertSee('Always on: Your sites, Account settings.')->assertSee('Not changed yet.');
        $this->put('/platform/tools', ['shown' => $all, 'on' => array_values(array_diff($all, ['wallet', 'calendar.video']))])->assertRedirect('/platform/tools')
            ->assertSessionHas('status', 'Saved. Switched off: Calendar & bookings: Video meetings, Wallet. Switched on: Inventory, Connect AI, Parcels: Cash on delivery with BharatShip.');
        $this->assertSame(['off' => ['calendar.video', 'wallet'], 'on' => ['inventory', 'mcp', 'parcels.bharatship-cod']], app(PlatformSettingsRepository::class)->read('tools'));
        $html = $this->get('/platform/tools')->assertOk()->assertSee('by Root')->getContent();
        $this->assertMatchesRegularExpression('/value="calendar" checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="wallet" checked/', $html);

        $this->put('/platform/tools', ['shown' => $all, 'on' => $all])->assertSessionHas('status', 'Saved. Switched on: Calendar & bookings: Video meetings, Wallet.');
        $this->put('/platform/tools', ['shown' => $all, 'on' => $all])->assertSessionHas('status', 'Saved. Nothing changed.');
    }

    public function test_a_broken_or_old_form_cannot_switch_things_off_by_accident(): void
    {
        $this->actingAs($this->admin);
        $this->put('/platform/tools', [])->assertSessionHasErrors('shown');
        $this->put('/platform/tools', ['shown' => ['calendar', 'nonsense'], 'on' => []])->assertSessionHasErrors();
        $this->put('/platform/tools', ['shown' => 'calendar'])->assertSessionHasErrors('shown');
        $this->assertTrue(app(ToolSwitches::class)->on('calendar'));
        // The marketplaces have a page of their own. A page opened before that cannot switch them.
        $this->put('/platform/tools', ['shown' => ['inventory', 'inventory.amazon'], 'on' => ['inventory', 'inventory.amazon']])->assertSessionHasErrors('shown.1');
        $this->assertFalse(app(ToolSwitches::class)->switchedOn('inventory.amazon'));

        // Tools the form did not show keep their switch, on or off.
        $this->off('billing');
        $this->put('/platform/tools', ['shown' => ['wallet'], 'on' => []])->assertSessionHasNoErrors();
        $this->assertSame(['billing', 'wallet'], app(PlatformSettingsRepository::class)->read('tools')['off']);
    }

    public function test_a_tool_that_starts_off_waits_for_the_platform_owner(): void
    {
        $tools = fn (): ToolSwitches => tap(app(), fn ($app) => $app->forgetScopedInstances())->make(ToolSwitches::class);
        $this->assertSame([false, false, true], [$tools()->on('inventory'), $tools()->on('inventory.amazon'), $tools()->on('calendar')]);
        // A choice saved before the tool existed does not switch it on, and saving something else does not either.
        app(PlatformSettingsRepository::class)->write('tools', ['off' => ['wallet']], $this->admin->id);
        $this->assertFalse($tools()->on('inventory'));
        $this->actingAs($this->admin)->put('/platform/tools', ['shown' => ['wallet'], 'on' => ['wallet']])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$tools()->on('inventory'), $tools()->on('wallet')]);
        $this->put('/platform/tools', ['shown' => ['inventory', 'inventory.alerts'], 'on' => ['inventory']]);
        $this->assertSame([true, false, true], [$tools()->on('inventory'), $tools()->on('inventory.alerts'), $tools()->on('inventory.woocommerce')]);
        // An option can start off too, also when its tool is on.
        $this->assertSame([false, false], [$tools()->on('inventory.amazon'), $tools()->on('inventory.flipkart')]);
    }

    public function test_an_option_goes_off_with_its_tool_and_comes_back_as_it_was(): void
    {
        $tools = app(ToolSwitches::class);
        $this->off('calendar', 'calendar.api');
        $this->assertSame([false, false, false], [$tools->on('calendar'), $tools->on('calendar.insights'), $tools->on('calendar.api')]);
        $this->assertTrue($tools->switchedOn('calendar.insights'));
        $this->off('calendar.api');
        $this->assertSame([true, true, false], [$tools->on('calendar'), $tools->on('calendar.insights'), $tools->on('calendar.api')]);

        // Booking & chat of a site needs one of the two; New site needs a kind of site.
        $this->off('calendar');
        $this->assertTrue($tools->on('connections'));
        $this->off('calendar', 'ai');
        $this->assertFalse($tools->on('connections'));
        $this->off('new.store');
        $this->assertTrue($tools->on('new'));
        $this->off('new.store', 'new.website');
        $this->assertFalse($tools->on('new'));
        $this->assertSame('new', $tools->blocking('makecommerce') === 'new.store' ? 'new' : $tools->blocking('makecommerce'));
    }

    public function test_the_platform_owner_can_always_switch_everything_on_again(): void
    {
        $this->off(...ToolCatalog::keys());
        $this->actingAs($this->admin)->get('/platform/tools')->assertOk();
        $this->get('/settings')->assertOk();
        $this->get('/calendar')->assertNotFound()->assertSee('Open Sidebar &amp; tools', false);
        $this->put('/platform/tools', ['shown' => $this->onThePage(), 'on' => $this->onThePage()])->assertSessionHasNoErrors();
        $this->get('/calendar')->assertOk();
    }

    public function test_everything_is_on_when_the_setting_cannot_be_read(): void
    {
        Schema::drop('platform_settings');
        $this->app->forgetScopedInstances();
        $this->get('/book/asha')->assertOk();
        $this->assertTrue(app(ToolSwitches::class)->on('calendar'));
    }

    // ---- The calendar ----

    public function test_a_calendar_that_is_off_takes_no_bookings_but_keeps_the_ones_there_are(): void
    {
        $attendee = app(BookingService::class)->book($this->type, $this->page, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $this->off('calendar');

        // Visitors: a friendly page, and their own booking still opens and can be cancelled.
        $this->get('/book/asha')->assertNotFound()->assertSee('Online booking is not available right now')->assertDontSee('Go to your sites');
        $this->post('/book/asha/'.$this->type->slug, ['start' => 1])->assertNotFound();
        $this->get('/booking/'.$attendee->manage_key)->assertOk();
        $this->post('/booking/'.$attendee->manage_key.'/cancel')->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $attendee->booking->fresh()->status);

        // Customers: the screens say so, and background requests get a short answer.
        $this->actingAs($this->owner)->get('/calendar')->assertNotFound()->assertSee('Calendar &amp; bookings is switched off', false)->assertDontSee('Open Sidebar');
        $this->getJson('/calendar/types')->assertNotFound()->assertJson(['message' => 'Calendar & bookings is switched off right now. Nothing was deleted.']);
        $this->getJson('/api/v1/bookings')->assertNotFound()->assertJsonStructure(['message']);
        $this->assertSame(1, DB::table('cal_event_types')->count());
        $this->off();
        $this->get('/calendar')->assertOk();
        $this->get('/book/asha')->assertOk();
    }

    public function test_each_calendar_option_is_hidden_blocked_and_stops_working(): void
    {
        foreach (['calendar.payments', 'calendar.api'] as $feature) {
            $this->feature($feature);
        }
        $this->actingAs($this->owner);
        $url = '?workspace='.$this->workspace->id;
        $this->get('/calendar'.$url)->assertSee('Insights')->assertSee('API &amp; webhooks', false)->assertSee('Contacts')->assertSee('Payments');
        $this->off('calendar.contacts', 'calendar.insights', 'calendar.payments', 'calendar.api', 'calendar.sync', 'calendar.video');
        $this->get('/calendar'.$url)->assertOk()->assertDontSee('Insights')->assertDontSee('API &amp; webhooks', false)->assertDontSee('/calendar/contacts', false)->assertDontSee('/calendar/payments', false);
        foreach (['contacts', 'insights', 'payments', 'developers', 'connect/google'] as $path) {
            $this->get('/calendar/'.$path.$url)->assertNotFound();
        }
        $this->assertFalse(app(PaidBookings::class)->enabled($this->workspace->id));
        $this->assertFalse(app(Webhooks::class)->enabled($this->workspace->id));
        $this->get('/calendar/availability'.$url)->assertOk()->assertDontSee('Connected calendars');
        $this->get('/calendar/types/'.$this->type->id.$url)->assertOk()->assertDontSee('connect a payment account');
        // A refund that failed can still be sent again, and paid bookings are still confirmed.
        $this->assertNull(app(ToolSwitches::class)->blocking('calendar.payments.retry-refund'));
        $this->assertNull(app(ToolSwitches::class)->blocking('calendar.payments.webhook'));
    }

    public function test_a_connected_calendar_can_be_disconnected_while_sync_is_off(): void
    {
        $id = DB::table('cal_connections')->insertGetId(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'provider' => 'google', 'account_email' => 'asha@gmail.test',
            'access_token' => encrypt('x'), 'status' => 'active', 'check_busy' => true, 'add_bookings' => true, 'created_at' => now(), 'updated_at' => now()]);
        $this->off('calendar.sync');
        $this->actingAs($this->owner)->get('/calendar/availability?workspace='.$this->workspace->id)->assertOk()->assertSee('asha@gmail.test')->assertSee('Calendar sync is switched off')->assertDontSee('Check now');
        $this->post('/calendar/connections/'.$id.'/sync')->assertNotFound();
        $this->delete('/calendar/connections/'.$id)->assertRedirect();
        $this->assertSame(0, DB::table('cal_connections')->count());
    }

    public function test_plan_features_of_a_tool_that_is_off_are_not_shown_to_customers(): void
    {
        $this->feature('calendar.api');
        $plan = DB::table('billing_subscriptions')->where('workspace_id', $this->workspace->id)->value('plan_id');
        // Seats, pictures and the like are always listed too; only the calendar counts here, so the stock tables are not made.
        (require database_path('migrations/2026_11_30_000003_create_workspace_invitations.php'))->up();
        (require database_path('migrations/2027_01_24_000002_invite_people_to_one_site.php'))->up();
        $keys = fn () => collect(app(UsageMeter::class)->rows($this->workspace->id, $plan))->flatten(1)->pluck('key')->filter(fn (string $key): bool => str_starts_with($key, 'calendar.'))->sort()->values()->all();
        $this->off('inventory');
        $this->assertSame(['calendar.api', 'calendar.event_types'], $keys());
        $this->off('inventory', 'calendar.api');
        $this->assertSame(['calendar.event_types'], $keys());
        $this->off('inventory', 'calendar');
        $this->assertSame([], $keys());
    }

    // ---- Sites and chatbots ----

    /** @return array{0: Tenant, 1: object, 2: string} a site with a booking button and a chatbot */
    private function connected(): array
    {
        $site = $this->site($this->owner, 'Kora');
        app(SiteConnections::class)->saveForPage($this->owner, $this->page, [$site->id]);
        $assistant = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $assistant, 'workspace_id' => $this->workspace->id, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $this->owner->id,
            'active' => true, 'active_release_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        foreach (['ai.deployments', 'ai.storefront_chatbot', 'ai.assistants'] as $key) {
            $this->feature($key, 3);
        }
        $id = app(WidgetDeployments::class)->save($this->owner, $assistant, ['name' => 'Kora chat', 'site' => $site->id, 'greeting' => 'Hi', 'theme' => 'teal', 'position' => 'right',
            'daily_limit' => '10', 'monthly_limit' => '100', 'consent' => 1, 'enabled' => 1, 'ai_replies' => 1, 'booking' => 'page:'.$this->page->id]);

        return [$site, DB::table('ai_deployments')->where('id', $id)->first(), $assistant];
    }

    public function test_buttons_and_chatbots_leave_the_sites_with_their_tools(): void
    {
        [$site, $chat] = $this->connected();
        $shown = function () use ($site): array {
            $w = app(SiteConnections::class)->widgets($site);

            return [(bool) $w['button'], (bool) $w['chat'], app(SiteConnections::class)->publicPages($site)->isNotEmpty()];
        };
        $status = fn () => $this->get('/widget/'.$chat->id.'?origin='.urlencode($chat->origin))->getStatusCode();
        $this->assertSame([true, true, true, 200], [...$shown(), $status()]);
        $this->assertNotNull(app(ChatBooking::class)->target($chat));

        $this->off('calendar');
        $this->assertSame([false, true, false, 200], [...$shown(), $status()]);
        $this->assertNull(app(ChatBooking::class)->target($chat));
        foreach (['ai', 'ai.chatbot'] as $key) {
            $this->off($key);
            $this->assertSame([true, false, true, 404], [...$shown(), $status()], $key);
            $this->get('/widget/'.$chat->id.'/launcher?origin='.urlencode($chat->origin))->assertNotFound();
        }
        $this->off('connections');
        $this->assertSame([false, false, false, 404], [...$shown(), $status()]);
        $this->off();
        $this->assertSame([true, true, true, 200], [...$shown(), $status()]);
    }

    public function test_the_site_screen_shows_only_the_half_that_is_on(): void
    {
        [$site] = $this->connected();
        $this->actingAs($this->owner);
        $url = '/sites/'.$site->id.'/booking-chat';
        $this->off('ai.chatbot');
        $this->get($url)->assertOk()->assertSee('Booking pages of this site')->assertDontSee('Kora chat');
        $this->off('calendar');
        $this->get($url)->assertOk()->assertDontSee('Booking pages of this site')->assertSee('Kora chat');
        $this->put($url, ['button_side' => 'left'])->assertNotFound(); // Would disconnect every page.
        $this->assertSame(1, DB::table('cal_booking_page_sites')->count());
        $this->off('calendar', 'ai.chatbot');
        $this->get($url)->assertNotFound();
    }

    public function test_saving_while_a_related_tool_is_off_loses_no_settings(): void
    {
        [$site, $chat, $assistant] = $this->connected();
        $this->actingAs($this->owner);
        // The booking page form leaves the sites alone while they are not shown.
        $this->off('connections');
        $this->get('/calendar/pages?workspace='.$this->workspace->id)->assertOk()->assertDontSee('Show on my websites')->assertDontSee('On Kora');
        $this->put('/calendar/pages/'.$this->page->id, ['title' => 'Book Asha now', 'slug' => 'asha', 'is_active' => 1, 'event_types' => [$this->type->id]])->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('cal_booking_page_sites')->where('tenant_id', $site->id)->count());

        // The chatbot form carries its booking page along while the calendar is off.
        $this->off('calendar');
        $this->get('/ai/assistants/'.$assistant.'/deployments')->assertOk()->assertSee('<input type="hidden" name="booking" value="page:'.$this->page->id.'">', false)
            ->assertDontSee('/calendar/availability', false);
        $this->put('/ai/assistants/'.$assistant.'/deployments/'.$chat->id, ['name' => 'Kora chat', 'site' => $site->id, 'greeting' => 'Hello', 'theme' => 'teal', 'position' => 'right',
            'daily_limit' => '10', 'monthly_limit' => '100', 'consent' => 1, 'enabled' => 1, 'ai_replies' => 1, 'booking' => 'page:'.$this->page->id])->assertSessionHasNoErrors();
        $this->assertSame([$this->page->id, 'Hello'], array_values((array) DB::table('ai_deployments')->where('id', $chat->id)->first(['booking_page_id', 'greeting'])));
    }
}
