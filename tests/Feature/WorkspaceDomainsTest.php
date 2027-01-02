<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Mail\CalendarBookingMail;
use App\Models\Calendar\BookingAttendee;
use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Services\Calendar\CalendarAccess;
use App\Services\Calendar\Ics;
use App\Services\Calendar\OwnAddress;
use App\Services\DomainProbe;
use App\Services\SiteConnections;
use App\Services\SiteDomains;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Concerns\MakesStores;
use Tests\TestCase;

/** A domain is proved once; then any address under it opens a site or a booking page. */
final class WorkspaceDomainsTest extends TestCase
{
    use MakesStores;

    private const SCREEN = 'http://127.0.0.1/dashboard/domains';

    private DomainProbe $world;

    protected function setUp(): void
    {
        parent::setUp();
        $this->makeStores();
        Queue::fake();
        $this->world = new class extends DomainProbe
        {
            public array $txt = [];

            public array $ips = [];

            public bool $safe = true;

            /** Names whose name servers do not answer. */
            public array $silent = [];

            /** Names that were looked up. */
            public array $asked = [];

            public function txt(string $name): array
            {
                return $this->txt[$name] ?? [];
            }

            public function addresses(string $name): ?array
            {
                $this->asked[] = $name;
                if (str_starts_with($name, 'crash.')) {
                    throw new \RuntimeException('Something broke.');
                }
                if (in_array($name, $this->silent, true)) {
                    return null;
                }

                return $this->ips[$name] ?? [];
            }

            public function secure(string $name): bool
            {
                return $this->safe;
            }
        };
        $this->app->instance(DomainProbe::class, $this->world);
        config(['platform.server_ips' => '203.0.113.9']);
        $this->actingAs($this->owner);
    }

    private function bookingPage(string $slug = 'asha'): BookingPage
    {
        $workspace = app(CalendarAccess::class)->workspace($this->owner, null);
        Schedule::firstOrCreate(['workspace_id' => $workspace->id, 'user_id' => $this->owner->id, 'is_default' => true],
            ['name' => 'Working hours', 'timezone' => 'Asia/Kolkata', 'weekly' => Schedule::defaultWeekly(), 'overrides' => []]);
        $type = EventType::create(['workspace_id' => $workspace->id, 'slug' => 'intro-'.$slug, 'title' => 'Intro call', 'kind' => 'one_on_one', 'durations' => [60], 'location' => 'custom_url',
            'location_details' => 'https://meet.example.test/asha', 'min_notice_minutes' => 0, 'max_advance_days' => 60, 'created_by' => $this->owner->id]);
        $type->hosts()->attach($this->owner->id, ['weight' => 1, 'is_active' => true]);
        $page = BookingPage::create(['workspace_id' => $workspace->id, 'slug' => $slug, 'title' => 'Meet '.ucfirst($slug)]);
        $page->eventTypes()->attach($type->id, ['position' => 0]);

        return $page;
    }

    /** Connected and proved, as most of these tests begin. */
    private function connected(string $domain = 'brand.example'): object
    {
        $this->post(self::SCREEN, ['domain' => $domain])->assertSessionHasNoErrors();
        $row = DB::table('workspace_domains')->where('domain', $domain)->sole();
        $this->world->txt['_site-check.'.$domain] = [$row->token];
        $this->post(self::SCREEN.'/'.$row->id.'/check')->assertSessionHas('status', fn (string $s) => str_contains($s, 'is yours'));

        return DB::table('workspace_domains')->find($row->id);
    }

    private function opens(object $domain, string $address, string $what, bool $leadsHere = true): \Illuminate\Testing\TestResponse
    {
        if ($leadsHere) {
            $this->world->ips[ltrim($address.'.'.$domain->domain, '.')] = ['203.0.113.9'];
        }

        return $this->post(self::SCREEN.'/'.$domain->id.'/addresses', ['address' => $address, 'opens' => $what]);
    }

    public function test_one_proof_opens_a_site_a_store_and_a_booking_page(): void
    {
        $shop = $this->site('brand-shop');
        $page = $this->bookingPage();
        $this->get(self::SCREEN)->assertOk()->assertSee('Connect your domain');
        foreach (['localhost', 'not a name', '203.0.113.9'] as $bad) {
            $this->post(self::SCREEN, ['domain' => $bad])->assertSessionHasErrors('domain');
        }
        $this->post(self::SCREEN, ['domain' => 'https://WWW.Brand.example/'])->assertSessionHasNoErrors();
        $row = DB::table('workspace_domains')->sole();
        $this->assertSame('brand.example', $row->domain);
        // The steps, with everything to copy.
        $this->get(self::SCREEN)->assertOk()->assertSee('_site-check')->assertSee($row->token)->assertSee('203.0.113.9')->assertSee('Cloudflare')->assertSee('Waiting for the records');

        // Chosen before the records are in: nothing answers yet.
        $this->opens($row, 'shop', 'site:'.$shop->id)->assertSessionHasNoErrors();
        $this->post(self::SCREEN.'/'.$row->id.'/check')->assertSessionHas('status', fn (string $s) => str_contains($s, 'TXT record is not there'));
        $this->get('http://shop.brand.example/')->assertNotFound();

        $this->world->txt['_site-check.brand.example'] = ['v=spf1 -all', $row->token];
        $this->post(self::SCREEN.'/'.$row->id.'/check')->assertSessionHas('status', 'shop.brand.example works.');
        $this->get('http://shop.brand.example/')->assertOk();
        $this->assertSame('shop.brand.example', $shop->refresh()->main_domain);

        // No second proof for the next one.
        $row = DB::table('workspace_domains')->sole();
        $this->opens($row, 'book', 'page:'.$page->id)->assertSessionHas('status', fn (string $s) => str_contains($s, 'book.brand.example works.'));
        $this->get('http://book.brand.example/')->assertOk()->assertSee('Meet Asha');
        $this->assertSame(['book.brand.example', 'shop.brand.example'], app(SiteDomains::class)->leadingHere());
        $this->get(self::SCREEN)->assertOk()->assertSee('https://book.brand.example')->assertSee('main address');
    }

    public function test_a_booking_page_stays_on_its_own_domain_and_opens_nothing_else_there(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-01-04 00:00:00', 'UTC'));
        $page = $this->bookingPage();
        $other = $this->bookingPage('ravi');
        $this->opens($this->connected(), 'book', 'page:'.$page->id);
        $here = 'http://book.brand.example';
        auth()->logout();

        $this->get($here.'/')->assertOk()->assertSee($here.'/book/asha/intro-asha')->assertDontSee('/auth/login');
        $this->get($here.'/intro-asha?tz=Asia/Kolkata')->assertRedirect($here.'/book/asha/intro-asha?tz=Asia%2FKolkata');
        $this->get($here.'/book/asha/intro-asha')->assertOk();
        foreach (['/auth/login', '/auth/register', '/dashboard', '/dashboard/domains', '/sites', '/book/ravi', '/nothing', '/cart', '/billing'] as $closed) {
            $this->get($here.$closed)->assertNotFound();
        }
        $this->get('http://other.brand.example/')->assertNotFound();

        $res = $this->post($here.'/book/asha/intro-asha', ['start' => '2027-01-05T03:30:00Z', 'duration' => 60, 'tz' => 'Asia/Kolkata', 'name' => 'Ravi', 'email' => 'ravi@example.test', 'request_id' => (string) Str::uuid()]);
        $attendee = BookingAttendee::query()->sole();
        $res->assertRedirect($here.'/booking/'.$attendee->manage_key);
        $this->get($here.'/booking/'.$attendee->manage_key)->assertOk()->assertSee($here.'/booking/'.$attendee->manage_key.'/reschedule');
        $this->get('http://127.0.0.1/booking/'.$attendee->manage_key)->assertOk();

        // The booking of another page is not shown under this name.
        $this->opensElsewhere($other, $attendee);

        // Emails and calendar files carry the domain; the host's own link leads into the tool.
        $booking = $attendee->booking->load('attendees', 'page');
        $mail = (new CalendarBookingMail($booking, 'created', 'attendee', $attendee, 'Asia/Kolkata'))->build();
        $this->assertSame('https://book.brand.example/booking/'.$attendee->manage_key, $mail->viewData['manageUrl']);
        $this->assertSame('https://book.brand.example/book/asha', $mail->viewData['bookAgainUrl']);
        $flat = fn (string $ics): string => str_replace("\r\n ", '', $ics);
        $this->assertStringContainsString('https://book.brand.example/booking/', $flat(Ics::forBooking($booking, 'attendee', $attendee)));
        $this->assertStringNotContainsString('book.brand.example', $flat(Ics::forBooking($booking, 'host', null)));
        Carbon::setTestNow();
    }

    private function opensElsewhere(BookingPage $other, BookingAttendee $attendee): void
    {
        $this->actingAs($this->owner);
        $this->opens(DB::table('workspace_domains')->sole(), 'ravi', 'page:'.$other->id)->assertSessionHasNoErrors();
        $this->get('http://ravi.brand.example/')->assertOk();
        $this->get('http://ravi.brand.example/booking/'.$attendee->manage_key)->assertNotFound();
    }

    public function test_links_never_use_an_address_that_stopped(): void
    {
        $page = $this->bookingPage();
        $site = $this->site('brand-site', 'dynamic_website');
        $domain = $this->connected();
        $this->opens($domain, 'book', 'page:'.$page->id);
        $this->opens($domain, '', 'page:'.$page->id);
        $this->assertSame('https://book.brand.example/book/asha', OwnAddress::link($page->refresh(), 'book.page', 'asha'));
        $this->assertStringStartsWith('https://book.brand.example/book/asha?site=', SiteConnections::bookingUrl($site, $page));

        $second = DB::table('site_domains')->where('domain', 'brand.example')->value('id');
        $this->put(self::SCREEN.'/addresses/'.$second.'/main')->assertSessionHasNoErrors();
        $this->assertSame('brand.example', $page->refresh()->main_domain);
        // Its A record is gone: the other address takes over, and then the first one of all.
        unset($this->world->ips['brand.example']);
        $this->checks($domain, 2);
        $this->assertSame('brand.example', $page->refresh()->main_domain, 'One or two missed answers change nothing.');
        $this->checks($domain, 1);
        $this->assertSame('book.brand.example', $page->refresh()->main_domain);
        $this->put(self::SCREEN.'/addresses/'.$second.'/main')->assertSessionHasErrors('address');
        $this->world->safe = false;
        $this->checks($domain, SiteDomains::PATIENCE);
        $this->assertNull($page->refresh()->main_domain);
        $this->assertSame(route('book.page', 'asha'), OwnAddress::link($page, 'book.page', 'asha'));

        // Deleting the page frees its addresses.
        $page->delete();
        $this->assertSame(0, DB::table('site_domains')->count());
    }

    private function checks(object $domain, int $times): void
    {
        for ($i = 0; $i < $times; $i++) {
            $this->post(self::SCREEN.'/'.$domain->id.'/check')->assertSessionHasNoErrors();
        }
    }

    public function test_a_working_address_outlasts_name_servers_that_do_not_answer(): void
    {
        $domain = $this->connected();
        $this->opens($domain, 'book', 'page:'.$this->bookingPage()->id);
        $this->world->silent = ['book.brand.example'];
        $this->checks($domain, 6);
        $this->assertSame(['book.brand.example'], app(SiteDomains::class)->leadingHere());
        $this->world->silent = [];
        // It came back between two misses, so the count begins anew.
        $ips = $this->world->ips;
        foreach ([[], $ips, []] as $now) {
            $this->world->ips = $now;
            $this->checks($domain, $now === [] ? 2 : 1);
        }
        $this->assertSame(['book.brand.example'], app(SiteDomains::class)->leadingHere());
        $this->checks($domain, 1);
        $this->assertSame([], app(SiteDomains::class)->leadingHere());
    }

    public function test_every_address_gets_its_turn_whatever_happens_to_the_others(): void
    {
        $domain = $this->connected();
        $page = $this->bookingPage();
        $closed = $this->site('brand-closed', 'dynamic_website');
        $rows = [];
        foreach (range(1, 150) as $i) {
            $rows[] = ['tenant_id' => $closed->id, 'booking_page_id' => null, 'domain' => 'closed'.$i.'.brand.example'];
            $rows[] = ['tenant_id' => null, 'booking_page_id' => $page->id, 'domain' => $i <= 120 ? 'crash.a'.$i.'.brand.example' : 'good'.$i.'.brand.example'];
        }
        DB::table('site_domains')->insert(array_map(fn (array $r): array => $r + ['workspace_domain_id' => $domain->id, 'token' => 'x', 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now()], $rows));
        $closed->forceFill(['status' => 'suspended'])->save();
        foreach (range(121, 150) as $i) {
            $this->world->ips['good'.$i.'.brand.example'] = ['203.0.113.9'];
        }
        \Illuminate\Support\Facades\Log::spy();
        app(SiteDomains::class)->checkAll();
        $this->assertSame(30, DB::table('site_domains')->whereNotNull('secure_at')->count());
        // Nobody is asked about twice before the turn comes round, and the ones that broke come round too.
        $this->world->asked = [];
        $this->assertSame(0, app(SiteDomains::class)->checkAll());
        $this->travel(31)->minutes();
        app(SiteDomains::class)->checkAll();
        $this->assertCount(120, $this->world->asked);
        // No time left: nothing is begun, and nothing is lost.
        $this->travel(2)->days();
        $this->assertSame(0, app(SiteDomains::class)->checkAll(0));
        $this->assertSame(150, app(SiteDomains::class)->checkAll());
    }

    public function test_the_owner_reads_why_an_address_does_not_work(): void
    {
        $domain = $this->connected();
        $this->world->safe = false;
        $this->opens($domain, 'book', 'page:'.$this->bookingPage()->id);
        $this->get(self::SCREEN)->assertOk()->assertSee('Certificate is being made')->assertDontSee('Needs a look');
        $addresses = app(SiteDomains::class);
        $this->assertSame(1, $addresses->certificates(["book.brand.example caa\n", "book.brand.example <b>\n", "nobody.example dns\n", "\n"]));
        $this->get(self::SCREEN)->assertSee('Needs a look')->assertSee('A CAA record of the domain forbids');
        // A second record that leads elsewhere is seen here already.
        $this->world->ips['book.brand.example'][] = '198.51.100.7';
        $this->checks($domain, 1);
        $this->get(self::SCREEN)->assertSee('also leads to another server');
        $this->world->ips['book.brand.example'] = ['203.0.113.9'];
        $addresses->certificates(['book.brand.example ok']);
        $this->world->safe = true;
        $addresses->checkAll();
        $this->get(self::SCREEN)->assertSee('Works')->assertDontSee('Needs a look');
        // Trouble with the next certificate is not shown while the address works.
        $this->assertSame(1, $addresses->certificates(['book.brand.example limited']));
        $this->assertNull(DB::table('site_domains')->value('problem'));
        $this->artisan('domains:leading-here', ['--count' => true])->expectsOutput('book.brand.example')->expectsOutput('total 1')->assertSuccessful();
    }

    public function test_an_address_has_one_owner_and_only_that_account_can_touch_it(): void
    {
        $site = $this->site('brand-one', 'dynamic_website');
        $page = $this->bookingPage();
        $domain = $this->connected();
        $this->opens($domain, 'www', 'site:'.$site->id)->assertSessionHasNoErrors();
        $address = DB::table('site_domains')->sole();
        $this->opens($domain, 'www', 'page:'.$page->id)->assertSessionHasErrors('address');
        $this->opens($domain, 'bad name', 'page:'.$page->id)->assertSessionHasErrors('address');
        $this->opens($domain, 'x', 'page:999')->assertSessionHasErrors('opens');
        $this->post(self::SCREEN, ['domain' => 'brand.example'])->assertSessionHasErrors('domain');
        $this->post(self::SCREEN, ['domain' => 'shop.brand.example'])->assertSessionHasErrors('domain');

        // The screen of one site uses the proof too.
        $this->world->ips['two.brand.example'] = ['203.0.113.9'];
        $this->post($this->tool($site, '/live').'/domains', ['domain' => 'two.brand.example'])->assertSessionHasNoErrors();
        $this->get('http://two.brand.example/')->assertOk();

        $stranger = $this->person();
        $this->actingAs($stranger);
        $this->post(self::SCREEN, ['domain' => 'brand.example'])->assertSessionHasErrors('domain');
        foreach (['post' => '/'.$domain->id.'/check', 'delete' => '/'.$domain->id] as $how => $path) {
            $this->{$how}(self::SCREEN.$path)->assertNotFound();
        }
        $this->put(self::SCREEN.'/addresses/'.$address->id.'/main')->assertNotFound();
        $this->delete(self::SCREEN.'/addresses/'.$address->id)->assertNotFound();
        $this->post(self::SCREEN.'/'.$domain->id.'/addresses', ['address' => 'x', 'opens' => 'page:'.$page->id])->assertNotFound();
        // A domain of their own does not open somebody else's pages.
        $this->post(self::SCREEN, ['domain' => 'rival.example'])->assertSessionHasNoErrors();
        $rival = DB::table('workspace_domains')->where('domain', 'rival.example')->sole();
        $this->opens($rival, 'x', 'page:'.$page->id)->assertSessionHasErrors('opens');
        $this->opens($rival, 'x', 'site:'.$site->id)->assertSessionHasErrors('opens');

        $this->actingAs($this->owner);
        $this->delete(self::SCREEN.'/'.$domain->id)->assertSessionHasNoErrors();
        $this->assertSame(0, DB::table('site_domains')->count());
        $this->assertNull($site->refresh()->main_domain);
        $this->get('http://www.brand.example/')->assertNotFound();
        $this->get($this->host($site).'/')->assertOk();
    }

    public function test_an_address_proved_before_keeps_working_and_joins_its_domain(): void
    {
        $site = $this->site('brand-old', 'dynamic_website');
        $live = $this->tool($site, '/live').'/domains';
        $this->world->ips['www.brand.example'] = ['203.0.113.9'];
        $this->post($live, ['domain' => 'www.brand.example'])->assertSessionHasNoErrors();
        $row = DB::table('site_domains')->sole();
        $this->world->txt['_site-check.www.brand.example'] = [$row->token];
        $this->post($live.'/'.$row->id.'/check');
        $this->get(self::SCREEN)->assertOk()->assertSee('Addresses added to one site')->assertSee('www.brand.example');

        $this->post(self::SCREEN, ['domain' => 'brand.example'])->assertSessionHasNoErrors();
        $this->assertSame((int) DB::table('workspace_domains')->value('id'), (int) DB::table('site_domains')->value('workspace_domain_id'));
        // Not proved as a whole yet; the old address goes on.
        $this->get('http://www.brand.example/')->assertOk();
        app(SiteDomains::class)->checkAll();
        $this->get('http://www.brand.example/')->assertOk();
    }
}
