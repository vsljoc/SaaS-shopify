<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Http\Middleware\CheckBeforeSaving;
use App\Http\Middleware\ThrottlePerRoute;
use App\Models\Inventory\Channel;
use App\Models\Inventory\Item;
use App\Platform\Guides;
use App\Platform\Screens;
use App\Services\Attention;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use ReflectionClassConstant;
use Tests\Feature\Inventory\InventoryTestCase;

/** What stands around every screen: the menu, the alerts, "Find anything", and the checks before a form is sent. */
final class ToolShellTest extends InventoryTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->app->bind(AdminShellComposer::class, AdminShellComposer::class); // the real menu, not the stand-in
        // The list of sites leaves out the workspaces templates are built in.
        Schema::create('site_templates', function (Blueprint $t) {
            $t->id();
            $t->string('workspace_tenant_id')->nullable();
        });
        $this->actingAs($this->owner);
    }

    /** Asks "would you accept this?" the way resources/js/tool.js does. */
    private function asks(string $method, string $url, array $data, string $fields): TestResponse
    {
        return $this->{strtolower($method)}($url, $data, ['Precognition' => 'true', 'Precognition-Validate-Only' => $fields, 'Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest']);
    }

    private function menu(array $off = []): array
    {
        $this->switches($off);

        return app(Screens::class)->menu(auth()->user(), null);
    }

    public function test_every_screen_of_the_menu_exists_and_its_jobs_too(): void
    {
        $screens = (new ReflectionClassConstant(Screens::class, 'SCREENS'))->getValue();
        foreach ($screens as $key => $screen) {
            $this->assertArrayHasKey($screen['area'], Screens::AREAS, $key);
            if ($key === 'mcp') {
                continue; // shown only by versions that have it
            }
            $this->assertTrue(Route::has($screen['route']), $key);
            foreach ($screen['jobs'] ?? [] as $title => $target) {
                $this->assertTrue(Route::has(explode('#', $target)[0]), $title);
            }
        }
    }

    public function test_the_menu_has_only_tools_that_are_on_and_the_platform_part_only_for_its_owner(): void
    {
        $menu = $this->menu();
        $keys = static fn (array $menu): array => array_merge(...array_map(static fn (array $a): array => array_column($a['items'], 'key'), array_values($menu)));
        $this->assertContains('inventory', $keys($menu));
        $this->assertContains('wallet', $keys($menu));
        $this->assertNotContains('orders', $keys($menu), 'screens of a site need a site');
        $this->assertArrayNotHasKey('owner', $menu);

        $this->assertNotContains('inventory', $keys($this->menu(['inventory', 'wallet'])));
        $this->assertNotContains('wallet', $keys($this->menu(['inventory', 'wallet'])));

        $this->actingAs($this->user('Boss', 'boss@example.test', 'super_admin'));
        $this->assertArrayHasKey('owner', $this->menu());
    }

    public function test_every_feature_has_a_guide_whose_steps_lead_to_a_screen(): void
    {
        $screens = (new ReflectionClassConstant(Screens::class, 'SCREENS'))->getValue();
        foreach (Guides::ALL as $key => $guide) {
            $this->assertArrayHasKey($key, $screens);
            foreach ($guide['steps'] as [$title, , $target]) {
                $this->assertTrue(Route::has(explode('#', $target)[0]), $key.': '.$title);
            }
        }

        $this->get(route('guides.index'))->assertOk()->assertSee('Setup guide')->assertSee(route('guides.show', 'inventory'));
        $this->get(route('guides.show', 'inventory'))->assertOk()->assertSee(Guides::ALL['inventory']['title'])->assertSee('Have this ready');
        $this->get(route('guides.show', 'nothing'))->assertNotFound();
    }

    public function test_every_small_page_named_above_a_screen_is_on_that_screen(): void
    {
        $seen = 0;
        foreach (File::allFiles(resource_path('views')) as $file) {
            $html = $file->getContents();
            if ($file->getRelativePath() === 'components' || ! preg_match('/<x-pages[^\n]*:of="(.*)" \/>/', $html, $tabs)) {
                continue;
            }
            $seen++;
            preg_match_all("/'([a-z-]+)' => /", $tabs[1], $names);
            preg_match_all("/@include\('([a-z.-]+)'/", $html, $parts);
            foreach ($parts[1] as $part) {
                $html .= File::get(resource_path('views/'.str_replace('.', '/', $part).'.blade.php'));
            }
            preg_match_all('/data-page="([a-z-]+)"/', $html, $pages);
            $this->assertSame([], array_values(array_diff($names[1], $pages[1])), $file->getRelativePathname());
            $this->assertSame([], array_values(array_diff($pages[1], $names[1])), $file->getRelativePathname());
        }
        $this->assertGreaterThan(20, $seen);
    }

    public function test_a_list_says_where_it_is_and_has_numbered_pages(): void
    {
        $rows = new LengthAwarePaginator(range(11, 20), 95, 10, 2, ['path' => 'http://127.0.0.1/list']);
        $this->assertStringContainsString('<span class="num">11</span> to <span class="num">20</span> of <span class="num">95</span>', (string) $rows->links());
        $this->assertStringContainsString('http://127.0.0.1/list?page=10', (string) $rows->links());
        $this->assertStringNotContainsString('class="pager"', (string) (new LengthAwarePaginator([1], 1, 10))->links());
    }

    public function test_a_route_belongs_to_the_screen_that_names_it_most_exactly(): void
    {
        $this->assertSame('marketplaces', Screens::current('inventory.channels.show'));
        $this->assertSame('inventory', Screens::current('inventory.history'));
        $this->assertSame('hours', Screens::current('calendar.availability'));
        $this->assertSame('calendar', Screens::current('calendar.pages.index'));
        $this->assertSame('payouts', Screens::current(null, 'wallet', true));
        $this->assertSame('wallet', Screens::current(null, 'wallet'));
        $this->assertNull(Screens::current('home'));
    }

    public function test_home_says_what_needs_a_look_worst_first_and_forgets_what_is_solved(): void
    {
        $this->channel('amazon', ['status' => Channel::PROBLEM, 'last_error' => 'Amazon refuses the key.']);
        $low = $this->item('LOW', 2, ['low_at' => 3]);
        $this->item('FINE', 50);

        $seen = app(Attention::class)->for($this->owner, collect(), true);
        $this->assertSame(['bad', 'warn'], array_column($seen['items'], 'level'));
        $this->assertSame(['marketplaces', 'inventory'], array_column($seen['items'], 'screen'));

        $this->get('/dashboard')->assertOk()
            ->assertSeeInOrder(['Amazon stopped: its stock is not updated', '1 product running low'])
            ->assertSee('Amazon refuses the key.')->assertSee('Alerts, 2');

        // Read once a minute, but read again after every change somebody makes.
        $this->put(route('inventory.items.update', $low), ['sku' => 'LOW', 'name' => 'Product LOW', 'low_at' => 0, 'buffer' => 0])->assertSessionHasNoErrors();
        $this->get('/dashboard')->assertOk()->assertSee('Amazon stopped')->assertDontSee('running low');
    }

    public function test_alerts_of_another_account_and_of_tools_that_are_off_stay_away(): void
    {
        $this->channel('amazon', ['status' => Channel::PROBLEM]);
        $other = $this->user('Ravi', 'ravi@example.test');
        $this->workspaceFor($other, 'Ravi Stores');
        $this->assertSame([], app(Attention::class)->for($other, collect(), true)['items']);

        // An alert that was read a moment ago does not outlive its tool either.
        $this->assertCount(1, app(Attention::class)->for($this->owner, collect(), true)['items']);
        $this->switches(['inventory']);
        $this->assertSame([], app(Attention::class)->for($this->owner, collect())['items']);
    }

    public function test_find_anything_finds_only_what_the_person_may_open(): void
    {
        $mine = $this->item('BLUE-1', 4, ['name' => 'Blue_mug']);
        $this->item('OTHER', 4, ['name' => 'Blueberry mug']);
        $other = $this->user('Ravi', 'ravi@example.test');
        $theirs = $this->workspaceFor($other, 'Ravi Stores');
        $this->book->create($theirs->id, ['sku' => 'BLUE-9', 'name' => 'Blue_mug of Ravi'], 1);

        $this->getJson('/find?q=blue_mug')->assertOk()->assertJsonCount(1, 'found')
            ->assertJsonPath('found.0.title', 'Blue_mug')->assertJsonPath('found.0.url', route('inventory.items.show', $mine->id));
        $this->getJson('/find?q=b')->assertOk()->assertJsonCount(0, 'found');
        $this->switches(['inventory']);
        Route::getRoutes()->getByName('find')->flushController(); // each visit builds its own
        $this->getJson('/find?q=blue_mug')->assertOk()->assertJsonCount(0, 'found');
        auth()->logout();
        $this->getJson('/find?q=blue_mug')->assertUnauthorized();
    }

    public function test_find_anything_finds_the_persons_own_sites_by_name_or_address(): void
    {
        $mine = $this->site($this->owner, 'Varnam Handlooms', ['site_type' => 'ecommerce']);
        $new = $this->site($this->owner, 'Varnam Studio', ['status' => 'provisioning_failed']);
        $this->site($this->user('Ravi', 'ravi@example.test'), 'Varnam of Ravi');

        $found = $this->getJson('/find?q=VARNAM')->assertOk()->assertJsonCount(2, 'found')->json('found');
        $urls = array_column($found, 'url', 'title');
        $this->assertSame(['Site', 'Site'], array_column($found, 'kind'));
        $this->assertSame(route('admin.orders.index', $mine->id), $urls['Varnam Handlooms']);
        $this->assertSame(route('sites.provisioning', $new->id), $urls['Varnam Studio']);
        $this->getJson('/find?q=varnam-handlooms.local')->assertOk()->assertJsonCount(1, 'found');
        $this->getJson('/find?q=%25%25')->assertOk()->assertJsonCount(0, 'found');
    }

    public function test_asking_before_saving_gives_the_words_of_the_save_and_saves_nothing(): void
    {
        $this->item('TAKEN', 1);
        $good = ['sku' => 'NEW', 'name' => 'New bowl', 'on_hand' => 3];
        $url = route('inventory.items.store');

        $this->asks('POST', $url, $good, 'sku,name,on_hand')->assertNoContent()->assertHeader('Precognition', 'true');
        $this->assertSame(1, Item::query()->count());

        $refused = $this->asks('POST', $url, ['sku' => 'TAKEN'] + $good, 'sku,name')->assertUnprocessable()->json('errors');
        $this->assertSame(['sku'], array_keys($refused));
        // The step that is being filled in is judged, not the ones that come later.
        $this->asks('POST', $url, ['name' => 'New bowl'], 'name')->assertNoContent();
        $this->assertSame(1, Item::query()->count());

        $this->post($url, $good)->assertSessionHasNoErrors();
        $this->assertSame(2, Item::query()->count());
    }

    public function test_asking_on_any_other_form_does_not_run_it(): void
    {
        $item = $this->item('KEEP', 5);
        $this->asks('POST', route('inventory.items.archive', $item), [], 'x')->assertNoContent();
        $this->assertNull($item->refresh()->archived_at);
        foreach (CheckBeforeSaving::INLINE as $name) {
            $this->assertTrue(Route::has($name), $name);
        }
    }

    public function test_a_form_is_asked_about_only_after_the_session_and_the_sign_in_are_read(): void
    {
        foreach (['inventory.items.store', 'settings.password', 'calendar.event-types.store'] as $name) {
            $order = array_map(static fn (string $m): string => explode(':', $m)[0], app('router')->gatherRouteMiddleware(Route::getRoutes()->getByName($name)));
            $asks = array_search(CheckBeforeSaving::class, $order, true);
            $this->assertIsInt($asks, $name);
            $before = array_slice($order, 0, $asks);
            foreach ([\Illuminate\Session\Middleware\StartSession::class, \Illuminate\Auth\Middleware\Authenticate::class, ThrottlePerRoute::class] as $needed) {
                if (in_array($needed, $order, true)) {
                    $this->assertContains($needed, $before, $name);
                }
            }
            $this->assertContains(\Illuminate\Auth\Middleware\Authenticate::class, $before, $name);
        }
    }

    public function test_a_visitor_learns_nothing_by_asking(): void
    {
        Route::post('/ask-visitor', static fn (\App\Http\Requests\UpdatePasswordRequest $r) => 'saved')->middleware('web');
        $this->asks('POST', '/ask-visitor', ['password' => 'x'], 'password')->assertUnprocessable();
        auth()->logout();
        $this->asks('POST', '/ask-visitor', ['password' => 'x'], 'password')->assertNoContent();
        $this->asks('POST', route('inventory.items.store'), ['name' => ''], 'name')->assertStatus(401);
    }

    public function test_asking_never_tells_whether_the_password_is_right(): void
    {
        $this->owner->forceFill(['password' => Hash::make('the-right-one-1')])->save();
        $url = route('settings.password');
        $new = ['password' => 'A-new-good-one-27', 'password_confirmation' => 'A-new-good-one-27'];
        foreach (['wrong-guess-1', 'the-right-one-1'] as $guess) {
            $this->asks('PUT', $url, ['current_password' => $guess] + $new, 'current_password')->assertNoContent();
        }
        $this->put($url, ['current_password' => 'wrong-guess-1'] + $new)->assertSessionHasErrors('current_password', null, 'password');
        $this->assertTrue(Hash::check('the-right-one-1', $this->owner->refresh()->password));
    }

    public function test_each_form_has_its_own_limit_and_questions_use_none_of_it(): void
    {
        foreach (['one', 'two'] as $name) {
            Route::post('/limit-'.$name, static fn () => 'ok')->middleware(['web', 'throttle:2,1'])->name('limit.'.$name);
        }
        Route::getRoutes()->refreshNameLookups();
        for ($i = 0; $i < 4; $i++) {
            $this->asks('POST', '/limit-one', ['a' => 1], 'a')->assertNoContent();
        }
        $this->post('/limit-one')->assertOk();
        $this->post('/limit-one')->assertOk();
        $this->post('/limit-one')->assertTooManyRequests();
        $this->post('/limit-two')->assertOk();
    }
}
