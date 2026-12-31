<?php

namespace Tests\Feature;

use App\Models\HotelBooking;
use App\Models\Tenant\SitePage;
use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SiteThemeRepository;
use App\Services\HotelBookingService;
use App\Support\TenantScope;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

class HotelBookingTest extends TestCase
{
    private array $schemas = [];
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $this->assertSame($database, DB::scalar('select current_database()'));
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
        } finally {
            parent::tearDown();
        }
    }

    private function site(string $slug, string $template): Tenant
    {
        $site = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Atlas Stays', 'domain' => $slug, 'template_key' => $template,
        ], 'dynamic_website');
        $this->schemas[] = $site->schema_name;
        (new ProvisionTenant($site->id))->handle();

        return Tenant::query()->findOrFail($site->id);
    }

    private function locationAndRoom(Tenant $site): int
    {
        $service = app(HotelBookingService::class);
        $service->saveLocation($this->owner, $site, [
            'name' => 'Jaipur', 'city' => 'Jaipur', 'active' => true,
        ]);
        $locationId = $service->locations($this->owner, $site)->firstOrFail()->id;
        $service->saveRoom($this->owner, $site, [
            'hotel_location_id' => $locationId, 'name' => 'Suite', 'capacity' => 2,
            'units' => 1, 'nightly_rate_minor' => 500000, 'active' => true,
        ]);

        return $service->locations($this->owner, $site)->firstOrFail()->rooms->firstOrFail()->id;
    }

    public function test_hotel_templates_are_published_and_owner_data_is_tenant_isolated(): void
    {
        $this->actingAs($this->owner);
        $this->get('/templates/hotel-grand-atlas/preview')->assertOk()->assertSee('Grand Atlas');
        $this->get('/templates/hotel-house-of-noor/preview')->assertOk()->assertSee('House of Noor');
        $first = $this->site('hotel-atlas-test', 'hotel-grand-atlas');
        $second = $this->site('hotel-noor-test', 'hotel-house-of-noor');
        $roomId = $this->locationAndRoom($first);
        $service = app(HotelBookingService::class);
        $this->assertCount(1, $service->locations($this->owner, $first));
        $this->assertCount(0, $service->locations($this->owner, $second));
        $this->get('/sites/'.$second->id.'/hotels')->assertOk()->assertDontSee('Suite');
        $this->post('/sites/'.$second->id.'/hotels/rooms/'.$roomId.'/inventory', [
            'stay_date' => now()->addDays(5)->toDateString(), 'available_units' => 0,
        ])->assertNotFound();
        $stranger = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->actingAs($stranger)->get('/sites/'.$first->id.'/hotels')->assertNotFound();
        $this->post('/sites/'.$first->id.'/hotels/locations', [
            'name' => 'Secret', 'city' => 'Jaipur', 'active' => 1,
        ])->assertForbidden();
    }

    public function test_booking_requires_publication_and_approval_rechecks_inventory(): void
    {
        Queue::fake();
        $site = $this->site('hotel-booking-test', 'hotel-grand-atlas');
        $roomId = $this->locationAndRoom($site);
        $service = app(HotelBookingService::class);
        $data = [
            'hotel_room_type_id' => $roomId,
            'check_in' => now()->addDays(5)->toDateString(),
            'check_out' => now()->addDays(7)->toDateString(),
            'guests' => 2, 'guest_name' => 'Guest One', 'guest_email' => 'guest@example.test',
        ];
        $this->assertFalse(app(SiteThemeRepository::class)->isLive($site));
        try {
            $service->request($site, $data);
            $this->fail('Unpublished site accepted a booking.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404, $e->getStatusCode());
        }

        $this->actingAs($this->owner)->postJson('/sites/'.$site->id.'/editor/publish')->assertOk();
        $this->assertTrue(app(SiteThemeRepository::class)->isLive($site));
        $this->get('http://'.$site->platform_host.'/')->assertOk()->assertSee('Suite');
        $this->get('http://'.$site->platform_host.'/stays?location=jaipur&guests=2')->assertOk()->assertSee('Suite');

        $first = $service->request($site, $data);
        $second = $service->request($site, array_replace($data, ['guest_email' => 'second@example.test']));
        $this->assertSame('pending', $first->status);
        $this->assertSame('approved', $service->decide($this->owner, $site, $first->id, true)->status);
        try {
            $service->decide($this->owner, $site, $second->id, true);
            $this->fail('Overlapping booking was approved.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('check_in', $e->errors());
        }
        $this->assertSame('pending', TenantScope::run($site, fn () => HotelBooking::query()->findOrFail($second->id)->status));
        $this->assertSame('rejected', $service->decide($this->owner, $site, $second->id, false)->status);
        Queue::assertPushed(\App\Jobs\SendHotelBookingDecision::class, 2);
    }

    public function test_rooms_are_priced_in_rupees_and_requests_that_cannot_be_approved_say_why(): void
    {
        Queue::fake();
        $site = $this->site('hotel-refusal-test', 'hotel-grand-atlas');
        $roomId = $this->locationAndRoom($site);
        $service = app(HotelBookingService::class);
        $this->actingAs($this->owner)->postJson('/sites/'.$site->id.'/editor/publish')->assertOk();
        $data = ['hotel_room_type_id' => $roomId, 'check_in' => now()->addDays(5)->toDateString(), 'check_out' => now()->addDays(7)->toDateString(),
            'guests' => 2, 'guest_name' => 'Guest One', 'guest_email' => 'guest@example.test'];
        $first = $service->request($site, $data);
        $second = $service->request($site, array_replace($data, ['guest_email' => 'second@example.test']));
        $this->assertSame([], $service->refusals($this->owner, $site, $service->bookings($this->owner, $site)));

        $service->decide($this->owner, $site, $first->id, true);
        $refusals = $service->refusals($this->owner, $site, $service->bookings($this->owner, $site));
        $this->assertSame([$second->id], array_keys($refusals));
        $this->get('/sites/'.$site->id.'/hotels')->assertOk()->assertSee($refusals[$second->id]);

        // Prices are typed in rupees; asking first saves nothing.
        $location = $service->locations($this->owner, $site)->firstOrFail();
        $rooms = 'http://127.0.0.1/sites/'.$site->id.'/hotels/rooms';
        $room = ['hotel_location_id' => $location->id, 'name' => 'Garden room', 'capacity' => 2, 'units' => 3, 'nightly_rate' => '4500.50', 'active' => 1];
        $this->postJson($rooms, $room, ['Precognition' => 'true', 'Precognition-Validate-Only' => 'name,nightly_rate'])->assertNoContent();
        $this->assertCount(1, $service->locations($this->owner, $site)->firstOrFail()->rooms);
        $this->post($rooms, $room)->assertSessionHasNoErrors();
        $this->assertSame(450050, (int) $service->locations($this->owner, $site)->firstOrFail()->rooms->firstWhere('name', 'Garden room')->nightly_rate_minor);

        $this->travel(6)->days();
        $this->assertSame('The first night has already passed.', $service->refusals($this->owner, $site, $service->bookings($this->owner, $site))[$second->id]);
    }

    public function test_custom_html_css_and_js_publish_only_to_the_right_tenant_and_page(): void
    {
        $first = $this->site('custom-hotel-first', 'hotel-grand-atlas');
        $second = $this->site('custom-hotel-second', 'hotel-house-of-noor');
        $homeId = TenantScope::run($first, fn () => SitePage::query()->where('kind', 'home')->value('id'));
        $this->actingAs($this->owner)
            ->get('/sites/'.$first->id.'/editor/custom-code?page_id='.$homeId)
            ->assertOk()->assertSee('Custom HTML');
        $this->put('/sites/'.$first->id.'/editor/custom-code', [
            'html' => '<div id="site-marker">Global mark</div>',
            'css' => '.hotel-logo { color: rgb(1, 2, 3); }',
            'js' => 'window.siteMarker = "global";',
        ])->assertRedirect();
        $this->put('/sites/'.$first->id.'/editor/custom-code', [
            'page_id' => $homeId,
            'html' => '<div id="page-marker">Home mark</div>',
            'css' => '.hotel-hero { outline: 1px solid red; }',
            'js' => 'window.pageMarker = "home";',
        ])->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertNotFound();
        $this->post('http://127.0.0.1/sites/'.$first->id.'/editor/custom-code/publish')->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertOk()
            ->assertSee('Global mark')->assertSee('Home mark')
            ->assertSee('/_custom-code/css/'.$homeId, false)
            ->assertSee('/_custom-code/js/'.$homeId, false);
        $this->get('http://'.$first->platform_host.'/_custom-code/css/'.$homeId)
            ->assertOk()->assertSee('rgb(1, 2, 3)')->assertSee('outline: 1px solid red');
        $this->get('http://'.$first->platform_host.'/_custom-code/js/'.$homeId)
            ->assertOk()->assertSee('window.siteMarker')->assertSee('window.pageMarker');
        $this->put('http://127.0.0.1/sites/'.$first->id.'/editor/custom-code', [
            'page_id' => $homeId, 'html' => '<div id="next-version">Next version</div>',
            'css' => '.next-version { color: blue; }', 'js' => 'window.nextVersion = true;',
        ])->assertRedirect();
        $this->get('http://'.$first->platform_host.'/')->assertOk()->assertSee('Home mark')->assertDontSee('Next version');
        $this->get('http://'.$first->platform_host.'/_custom-code/js/'.$homeId)->assertOk()->assertDontSee('nextVersion');
        $this->get('http://'.$first->platform_host.'/_custom-code/js/99999')->assertNotFound();
        $this->get('http://'.$second->platform_host.'/')->assertNotFound();
        $this->get('http://'.$second->platform_host.'/_custom-code/js')->assertNotFound();
        $this->get('http://127.0.0.1/sites/'.$first->id.'/preview/'.$homeId)->assertOk()->assertDontSee('Global mark')->assertDontSee('Home mark');

        $stranger = User::factory()->create([
            'role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->actingAs($stranger)->get('http://127.0.0.1/sites/'.$first->id.'/editor/custom-code')->assertNotFound();
        $this->put('http://127.0.0.1/sites/'.$first->id.'/editor/custom-code', ['js' => 'window.stolen = true'])->assertForbidden();
    }
}
