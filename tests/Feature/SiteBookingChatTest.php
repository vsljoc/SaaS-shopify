<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Services\SiteConnections;
use App\Site\Sections\Registry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Booking pages and the chatbot as visitors of a live site see them: the button, the chat script and the
 * Booking section. Runs against a disposable PostgreSQL schema (set PROVISIONING_TEST_DATABASE).
 */
class SiteBookingChatTest extends TestCase
{
    private array $schemas = [];

    private User $owner;

    private Tenant $site;

    private string $base;

    private string $editor;

    private string $workspace;

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $this->assertSame($database, DB::scalar('select current_database()'));
        $schema = 'booking_chat_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        config(['ai_widget.enabled' => true]);
        $this->withoutVite();

        $this->owner = User::factory()->create(['role' => 'admin', 'city' => 'Pune', 'state' => 'Maharashtra', 'country' => 'India', 'postal_code' => '411001']);
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, ['store_name' => 'Kora Books', 'domain' => 'kora-books'], 'ecommerce');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $this->site = Tenant::query()->findOrFail($tenant->id);
        $this->base = 'http://'.$this->site->platform_host;
        $this->editor = 'http://127.0.0.1/sites/'.$this->site->id.'/editor';
        $this->workspace = (string) Str::uuid();
        DB::table('workspaces')->insert(['id' => $this->workspace, 'owner_id' => $this->owner->id, 'name' => 'Office', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace, 'user_id' => $this->owner->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        try {
            if ($this->schemas) {
                tenancy()->end();
                foreach (array_reverse($this->schemas) as $schema) {
                    DB::statement('drop schema if exists '.$schema.' cascade');
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function bookingPage(string $slug, string $title, array $types): BookingPage
    {
        $page = BookingPage::create(['workspace_id' => $this->workspace, 'slug' => $slug, 'title' => $title]);
        foreach ($types as $i => $over) {
            $type = EventType::create($over + ['workspace_id' => $this->workspace, 'slug' => $slug.'-'.$i, 'kind' => 'one_on_one', 'durations' => [30], 'location' => 'phone', 'created_by' => $this->owner->id]);
            $page->eventTypes()->attach($type->id, ['position' => $i]);
        }

        return $page;
    }

    private function homeId(): int
    {
        tenancy()->initialize($this->site);
        try {
            return SitePage::query()->where('kind', 'home')->sole()->id;
        } finally {
            tenancy()->end();
        }
    }

    private function publishHome(array $sections): void
    {
        $this->putJson($this->editor.'/pages/'.$this->homeId(), ['sections' => $sections])->assertOk();
        $this->postJson($this->editor.'/publish')->assertOk();
    }

    public function test_the_booking_button_and_section_show_live_meeting_types(): void
    {
        $page = $this->bookingPage('asha-desk', 'Asha', [
            ['title' => 'Fitting <b>call</b>', 'durations' => [15, 30], 'description' => 'Bring your measurements.'], ['title' => 'Secret slot', 'is_hidden' => true], ['title' => 'Old visit', 'is_active' => false],
        ]);
        $section = app(Registry::class)->make('booking');
        $section['settings']['heading'] = 'Come and see us';
        $this->publishHome([app(Registry::class)->make('hero'), $section]);

        // Nothing connected: no empty section and no button for visitors; the editor says where to go.
        $this->get($this->base.'/')->assertOk()->assertDontSee('Come and see us')->assertDontSee('sf-book-btn')->assertDontSee('widget/v1.js');
        $this->get('http://127.0.0.1/sites/'.$this->site->id.'/preview/'.$this->homeId().'?editing=1')->assertOk()->assertSee('Choose booking pages under Booking', false);

        app(SiteConnections::class)->saveForSite($this->owner, $this->site, [$page->id], $page->id, 'Reserve a visit', 'right');
        $app = rtrim((string) config('app.url'), '/');
        // No publishing needed.
        $this->get($this->base.'/')->assertOk()
            ->assertSee('Come and see us')->assertSee('Fitting &lt;b&gt;call&lt;/b&gt;', false)->assertSee('15 or 30 min')->assertSee('Phone call')->assertSee('Bring your measurements.')
            ->assertDontSee('Secret slot')->assertDontSee('Old visit')
            ->assertSee('href="'.$app.'/book/asha-desk/asha-desk-0?site=kora-books"', false)
            ->assertSee('has-book-right', false)->assertSee('href="'.$app.'/book/asha-desk?site=kora-books"', false)->assertSee('Reserve a visit');
        // Nobody is sent away while paying, and the private preview has no floating button.
        $this->get($this->base.'/cart')->assertOk()->assertDontSee('sf-book-btn')->assertDontSee('has-book-right');
        $this->get('http://127.0.0.1/sites/'.$this->site->id.'/preview')->assertOk()->assertSee('Fitting')->assertDontSee('Reserve a visit');

        // A second page gets its own title; a page that is off disappears with its button.
        $team = $this->bookingPage('team-desk', 'The whole team', [['title' => 'Group tour']]);
        app(SiteConnections::class)->saveForPage($this->owner, $team, [$this->site->id]);
        $this->get($this->base.'/')->assertSeeInOrder(['Asha', 'Fitting', 'The whole team', 'Group tour']);
        $page->update(['is_active' => false]);
        $this->get($this->base.'/')->assertDontSee('Fitting')->assertDontSee('sf-book-btn')->assertSee('Group tour');
        $this->get('http://127.0.0.1/sites/'.$this->site->id.'/booking-chat')->assertOk()->assertSee('The whole team');
    }

    public function test_a_page_of_the_site_can_be_made_from_a_booking_page(): void
    {
        $page = $this->bookingPage('asha-desk', 'Asha at the desk', [['title' => 'Fitting'], ['title' => 'Secret slot', 'is_hidden' => true]]);
        $stranger = User::factory()->create(['role' => 'admin']);
        $office = (string) Str::uuid();
        DB::table('workspaces')->insert(['id' => $office, 'owner_id' => $stranger->id, 'name' => 'Other', 'created_at' => now(), 'updated_at' => now()]);
        $theirs = BookingPage::create(['workspace_id' => $office, 'slug' => 'mia', 'title' => 'Mia']);

        $this->get($this->editor)->assertOk()->assertSee('A booking page from your calendar');
        foreach ([['booking_page' => null], ['booking_page' => $theirs->id], ['booking_page' => 999999]] as $wrong) {
            $this->postJson($this->editor.'/pages', $wrong + ['title' => 'Book', 'from' => 'booking'])->assertUnprocessable()->assertJsonValidationErrors('booking_page');
        }
        // The booking page needs no connection first: both belong to the same person.
        $made = $this->postJson($this->editor.'/pages', ['title' => 'Book a fitting', 'from' => 'booking', 'booking_page' => $page->id])->assertCreated()->json();
        $settings = $made['sections'][0]['settings'];
        $this->assertSame(['booking', 'Asha at the desk', $page->id, 'times'], [$made['sections'][0]['type'], $settings['heading'], $settings['page'], $settings['layout']]);
        $this->postJson($this->editor.'/publish')->assertOk();

        // One meeting people may see: its times straight away, in a frame of the platform.
        $app = rtrim((string) config('app.url'), '/');
        $frame = $app.'/book/asha-desk/asha-desk-0?embed=1&site=kora-books';
        $address = $made['page']['url'];
        $this->get($address)->assertOk()->assertSee('Asha at the desk')->assertSee('data-book-frame', false)->assertSee(e($frame), false);
        $page->update(['is_active' => false]);
        $this->get($address)->assertDontSee('data-book-frame', false);
    }

    public function test_the_chatbot_script_is_on_the_site_only_while_visitors_can_use_it(): void
    {
        $this->publishHome([app(Registry::class)->make('hero')]);
        $assistant = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $assistant, 'workspace_id' => $this->workspace, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $this->owner->id,
            'active' => true, 'active_release_id' => (string) Str::uuid(), 'created_at' => now(), 'updated_at' => now()]);
        $chat = (string) Str::uuid();
        DB::table('ai_deployments')->insert(['id' => $chat, 'assistant_id' => $assistant, 'workspace_id' => $this->workspace, 'tenant_id' => $this->site->id, 'name' => 'Website', 'origin' => $this->base,
            'verification_token' => Str::random(40), 'verified_at' => now(), 'enabled' => true, 'version' => 1, 'greeting' => 'Hi', 'theme' => 'teal', 'position' => 'left',
            'daily_limit' => 10000000, 'monthly_limit' => 100000000, 'created_at' => now(), 'updated_at' => now()]);
        $script = 'data-chatbot="'.$chat.'"';
        foreach (['/', '/cart'] as $path) {
            $this->get($this->base.$path)->assertOk()->assertSee($script, false)->assertSee('has-chat-left', false);
        }
        $this->get('http://127.0.0.1/sites/'.$this->site->id.'/preview')->assertOk()->assertDontSee($script, false);
        DB::table('ai_deployments')->where('id', $chat)->update(['enabled' => false]);
        $this->get($this->base.'/')->assertOk()->assertDontSee($script, false)->assertDontSee('has-chat-left', false);
    }

    public function test_a_site_still_opens_when_the_connections_cannot_be_read(): void
    {
        $this->publishHome([app(Registry::class)->make('hero')]);
        DB::statement('alter table cal_booking_page_sites rename to cal_booking_page_sites_away');
        $this->get($this->base.'/')->assertOk()->assertDontSee('sf-book-btn');
    }
}
