<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\BookingPage;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Accounts;
use App\Services\Ai\AiCredits;
use App\Services\Ai\AiPlans;
use App\Services\Ai\WidgetDeployments;
use App\Services\SiteConnections;
use App\Services\StartSetups;
use Illuminate\Http\Request;
use App\Site\PageSlugs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/** Connect (any chatbot with any booking page and site), what is free, and the ready-made setups. */
final class ConnectAndStartTest extends CalendarTestCase
{
    private User $new;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class);
        config(['ai_widget.enabled' => true, 'app.url' => 'http://localhost', 'platform_billing.free' => $this->freeAllowance(),
            'platform_billing.free_tools' => (require config_path('platform_billing.php'))['free_tools'], 'platform_billing.free_credits' => 20]);
        $this->new = $this->user('Nia', 'nia@example.test');
        $this->actingAs($this->new);
    }

    private function make(string $setup, array $over = [])
    {
        return $this->post(route('start.make', $setup), $over + ['name' => 'Bright Clinic', 'parts' => ['booking', 'chatbot'], 'address' => '4 Hill Road', 'consent' => 1]);
    }

    public function test_a_setup_works_without_a_plan_or_a_site_and_everything_is_connected(): void
    {
        $this->get(route('start'))->assertOk()->assertSee('What do you want to make?')->assertSee('A chatbot')->assertSee('Salon or spa');
        $this->get(route('start.setup', 'clinic'))->assertOk()->assertSee('Consultation, 20 minutes');
        $this->get(route('start.setup', 'casino'))->assertNotFound();
        // A customer's own website may still have pages with these names.
        $this->assertFalse(PageSlugs::isReserved('start') || PageSlugs::isReserved('connect'));
        $this->make('clinic', ['address' => ''])->assertSessionHasErrors('address');
        $this->make('clinic', ['consent' => null])->assertSessionHasErrors('consent');
        $this->make('clinic', ['parts' => []])->assertSessionHasErrors('parts');
        $this->assertSame(0, BookingPage::query()->count());

        $this->make('clinic')->assertSessionHasNoErrors()->assertRedirectContains('/knowledge');
        $account = app(Accounts::class)->find($this->new->id)->id;
        $page = BookingPage::query()->sole();
        $bot = DB::table('ai_deployments')->sole();
        $this->assertSame([$account, 'bright-clinic', true, $bot->id], [$page->workspace_id, $page->slug, $page->is_active, $page->chat_deployment_id]);
        $this->assertSame([$account, $page->id, WidgetDeployments::PAGES_ONLY], [$bot->workspace_id, (int) $bot->booking_page_id, $bot->origin]);
        $this->assertSame('4 Hill Road', $page->eventTypes()->sole()->location_details);
        $this->get(route('book.page', 'bright-clinic'))->assertOk()->assertSee('Consultation');

        // The free credits come once, also after they are used.
        $units = AiCredits::units('20');
        $this->assertSame($units, (int) DB::table('ai_accounts')->where('workspace_id', $account)->value('balance'));
        DB::table('ai_credit_grants')->update(['remaining' => 0]);
        DB::table('ai_accounts')->update(['balance' => 0]);
        app(AiPlans::class)->sync($account);
        $this->assertSame(0, (int) DB::table('ai_accounts')->where('workspace_id', $account)->value('balance'));

        // A second one is more than what is free, and nothing half made stays behind.
        $this->make('coach')->assertSessionHasErrors('parts');
        $this->assertSame([1, 1, 1], [BookingPage::query()->count(), DB::table('cal_event_types')->where('workspace_id', $account)->count(), DB::table('ai_assistants')->count()]);
        $this->assertSame(1, app(AiPlans::class)->limit($account, 'calendar.event_types'));
        $this->assertSame(0, app(AiPlans::class)->limit($account, 'calendar.payments'));
    }

    public function test_the_site_made_after_a_setup_shows_its_booking_page_and_chatbot(): void
    {
        $this->make('clinic', ['parts' => ['booking', 'chatbot', 'site']])->assertRedirect(route('makewebsite', ['template' => 'dynamic-business-professional']))->assertSessionHas(StartSetups::SESSION);
        $account = app(Accounts::class)->find($this->new->id)->id;
        $site = $this->site($this->new, 'Bright', ['workspace_id' => $account, 'status' => 'provisioning']);
        $r = Request::create('/');
        $r->setLaravelSession($this->app['session.store']);
        app(StartSetups::class)->siteMade($r, $this->new, $site);
        $this->assertSame([(string) BookingPage::query()->value('id')], DB::table('cal_booking_page_sites')->where('tenant_id', $site->id)->where('show_button', true)->pluck('booking_page_id')->map(strval(...))->all());
        $this->assertSame((string) $site->id, DB::table('ai_deployments')->value('tenant_id'));
        $this->assertNull($this->app['session.store']->get(StartSetups::SESSION));
    }

    public function test_connect_joins_any_chatbot_page_and_site_of_the_account_and_nobody_elses(): void
    {
        $this->make('clinic');
        $account = app(Accounts::class)->find($this->new->id)->id;
        $bot = DB::table('ai_deployments')->sole();
        $page = BookingPage::query()->sole();
        $site = $this->site($this->new, 'Nia Studio', ['workspace_id' => $account]);
        $foreign = $this->site($this->owner, 'Foreign', ['workspace_id' => $this->workspace->id]);
        $theirs = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => 'theirs', 'title' => 'Their page']);

        $this->get(route('connect.index'))->assertOk()->assertSee('Bright Clinic')->assertSee('Nia Studio')->assertDontSee('Foreign')->assertDontSee('Their page')->assertDontSee('orkspace<');
        $save = fn (array $d) => $this->put(route('connect.chatbot', $bot->id), $d);
        $save(['site' => $foreign->id])->assertSessionHasErrors('site');
        $save(['site' => $site->id, 'pages' => [$theirs->id]])->assertSessionHasErrors('on_pages');
        $save(['site' => $site->id, 'booking' => 'page:'.$theirs->id])->assertSessionHasErrors('booking');
        $this->assertNull(DB::table('ai_deployments')->value('tenant_id'));

        $save(['site' => $site->id, 'pages' => [$page->id], 'booking' => 'page:'.$page->id])->assertSessionHasNoErrors();
        $now = DB::table('ai_deployments')->sole();
        $this->assertSame([(string) $site->id, 1, $page->id], [$now->tenant_id, (int) $now->enabled, (int) $now->booking_page_id]);
        $this->assertSame($bot->greeting, $now->greeting);
        $this->assertSame($bot->id, $page->refresh()->chat_deployment_id);

        // Off everywhere: it rests, and comes back when it gets a place.
        $save([])->assertSessionHasNoErrors();
        $this->assertSame([null, 0], [DB::table('ai_deployments')->value('tenant_id'), (int) DB::table('ai_deployments')->value('enabled')]);
        $save(['pages' => [$page->id]])->assertSessionHasNoErrors();
        $this->assertSame([WidgetDeployments::PAGES_ONLY, 1], [DB::table('ai_deployments')->value('origin'), (int) DB::table('ai_deployments')->value('enabled')]);

        $this->put(route('connect.page', $page->id), ['sites' => [$foreign->id]])->assertSessionHasErrors('sites');
        $this->put(route('connect.page', $theirs->id), ['sites' => [$site->id]])->assertNotFound();
        $this->put(route('connect.page', $page->id), ['sites' => [$site->id]])->assertSessionHasNoErrors();
        $this->assertSame([$page->id], app(SiteConnections::class)->linksOf($site)->pluck('booking_page_id')->map(intval(...))->all());
        $this->actingAs($this->owner)->put(route('connect.chatbot', $bot->id), [])->assertNotFound();
    }
}
