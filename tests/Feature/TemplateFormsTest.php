<?php

namespace Tests\Feature;

use App\Mail\NewLead;
use App\Models\Tenant;
use App\Models\Tenant\SiteLead;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Repositories\SiteThemeRepository;
use App\Services\HotelBookingService;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Every template, end to end (design/notes/LEADS.md): its demo shows the forms but never sends;
 * a site made from it has no sample addresses left, every button and link on its published pages
 * opens a page or a section that exists, and every form takes a message into Leads and emails
 * the owner. Same disposable PostgreSQL setup as PageBuilderTest.
 */
class TemplateFormsTest extends TestCase
{
    /** Template key => [kind, forms the published site shows (with a searched stay for Hotel 2)]. */
    public const TEMPLATES = [
        'dynamic-business-professional' => ['dynamic_website', 3],
        'saat' => ['dynamic_website', 1],
        'khulasa' => ['dynamic_website', 2],
        'moolank' => ['dynamic_website', 1],
        'dynamic-creative-portfolio' => ['dynamic_website', 2],
        'teen-patte' => ['dynamic_website', 1],
        'dum' => ['dynamic_website', 1],
        'katha-vachan' => ['dynamic_website', 1],
        'ecommerce-modern-store' => ['ecommerce', 2],
        'disha' => ['dynamic_website', 1],
        'ecommerce-editorial-boutique' => ['ecommerce', 2],
        'pattal' => ['dynamic_website', 2],
        'chulha' => ['dynamic_website', 2],
        'naam-ank' => ['dynamic_website', 1],
        'handloom-boutique' => ['ecommerce', 2],
        'lo-shu' => ['dynamic_website', 1],
        'kulhad' => ['dynamic_website', 1],
        'dhadkan' => ['dynamic_website', 2],
        'noir-reserve' => ['ecommerce', 2],
        'vyapaar-ank' => ['dynamic_website', 1],
        'swarna-jewels' => ['ecommerce', 1],
        'lakdi' => ['dynamic_website', 2],
        'baatcheet' => ['dynamic_website', 2],
        'kundli-ghar' => ['dynamic_website', 1],
        'corsa-motors' => ['dynamic_website', 1],
        'rashi-chakra' => ['dynamic_website', 2],
        'do-bun' => ['dynamic_website', 2],
        'do-roop' => ['dynamic_website', 2],
        'pulse-fitness' => ['dynamic_website', 1],
        'virasat' => ['dynamic_website', 2],
        'tadka-kitchen' => ['ecommerce', 1],
        'bhaap' => ['dynamic_website', 2],
        'muhurat' => ['dynamic_website', 1],
        'haveli-stays' => ['dynamic_website', 1],
        'milan' => ['dynamic_website', 1],
        'hotel-2' => ['dynamic_website', 2],
        'jaal' => ['dynamic_website', 1],
        'prashna' => ['dynamic_website', 1],
        'food-2' => ['dynamic_website', 1],
        'chandni' => ['dynamic_website', 2],
        'frame-studio' => ['dynamic_website', 2],
        'koyla' => ['dynamic_website', 1],
        'sparsh' => ['dynamic_website', 1],
        'ember-weddings' => ['dynamic_website', 2],
        'hatheli' => ['dynamic_website', 1],
        'meadow-weddings' => ['dynamic_website', 2],
        'hari-katori' => ['dynamic_website', 3],
        'gurukul' => ['dynamic_website', 1],
        'lumiere-photo' => ['dynamic_website', 1],
        'ratna' => ['ecommerce', 2],
        'pixel-production' => ['dynamic_website', 1],
        'roz' => ['dynamic_website', 1],
        'rudra' => ['ecommerce', 2],
        'maison-portrait' => ['ecommerce', 2],
        'sitara' => ['dynamic_website', 1],
        'canvas-portraits' => ['ecommerce', 2],
        'pangat' => ['dynamic_website', 1],
        'ank-guru' => ['dynamic_website', 2],
        'angara' => ['dynamic_website', 2],
        'noor' => ['dynamic_website', 2],
        'devdaar' => ['dynamic_website', 2],
        'pahiya' => ['dynamic_website', 2],
        'aangan' => ['dynamic_website', 1],
        'ek-panna' => ['dynamic_website', 1],
        'saans' => ['dynamic_website', 1],
        'mitti-and-me' => ['ecommerce', 2],
        'jhaag' => ['dynamic_website', 2],
        'manch' => ['dynamic_website', 1],
        'chaukhat' => ['dynamic_website', 2],
        'lekhak' => ['dynamic_website', 2],
        'neem-tale' => ['dynamic_website', 2],
        'nashta' => ['dynamic_website', 1],
        'parichay' => ['dynamic_website', 1],
        'jooda' => ['dynamic_website', 1],
        'sur' => ['dynamic_website', 2],
        'nabz' => ['dynamic_website', 1],
        'safar' => ['dynamic_website', 2],
        'subah' => ['ecommerce', 2],
        'acharya' => ['dynamic_website', 1],
        'baithak' => ['dynamic_website', 1],
        'tara' => ['dynamic_website', 2],
        'gamla' => ['dynamic_website', 1],
        'vedang' => ['dynamic_website', 2],
        'riyaaz' => ['dynamic_website', 1],
        'nikal-pado' => ['dynamic_website', 1],
        'palang' => ['ecommerce', 2],
        'dabba' => ['ecommerce', 2],
        'hisaab' => ['dynamic_website', 1],
        'naksha' => ['dynamic_website', 1],
        'mistri' => ['dynamic_website', 1],
    ];

    /** First path segments the store answers itself (not page-builder pages). */
    private const STORE_PATHS = ['shop', 'search', 'cart', 'account', 'checkout', 'order', 'products', 'collections', 'work'];

    private array $schemas = [];
    private User $owner;
    private string $diskRoot = '';

    protected function setUp(): void
    {
        parent::setUp();
        $database = getenv('PROVISIONING_TEST_DATABASE');
        if (! $database) {
            $this->markTestSkipped('Set PROVISIONING_TEST_DATABASE to opt into disposable PostgreSQL tests.');
        }
        $this->assertSame('pgsql', DB::getDefaultConnection());
        $this->assertStringEndsWith('_test', $database);
        $schema = 'provision_test_'.bin2hex(random_bytes(12));
        DB::statement('create schema '.$schema);
        $this->schemas[] = $schema;
        DB::statement('set search_path to '.$schema);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]), Artisan::output());
        $this->owner = User::factory()->create([
            'role' => 'admin', 'email' => 'owner@brand.test', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456',
        ]);
        $this->diskRoot = storage_path('framework/testing/disks/template-forms-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
        config(['starter.samples' => true]);
        $this->withoutDefer();
        Mail::fake();
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if ($this->diskRoot !== '') {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    public static function templates(): array
    {
        return array_combine(array_keys(self::TEMPLATES), array_map(fn ($k) => [$k], array_keys(self::TEMPLATES)));
    }

    public function test_every_template_is_covered(): void
    {
        $packs = array_map('basename', glob(resource_path('template-packs/*'), GLOB_ONLYDIR));
        $builtIns = array_map(fn ($f) => basename($f, '.json'), glob(resource_path('templates/*.json')));
        // The two hotel templates use booking requests, covered by HotelBookingTest, not Leads forms.
        $leadTemplates = array_values(array_diff(array_merge($packs, $builtIns), HotelBookingService::TEMPLATE_KEYS));
        $this->assertEqualsCanonicalizing($leadTemplates, array_keys(self::TEMPLATES), 'a new lead-form template gets a line in TEMPLATES');
    }

    #[DataProvider('templates')]
    public function test_the_demo_shows_the_forms_but_never_sends(string $key): void
    {
        $this->install($key);
        // A pack brings its own gallery picture; built-in templates ship theirs in public/images/templates.
        $card = app(\App\Site\TemplateRegistry::class)->find($key)['thumbnail'] ?? '';
        if (is_dir(resource_path('template-packs/'.$key))) {
            $this->assertFileExists(resource_path('template-packs/'.$key.'/thumbnail.webp'), $key.' pack has a thumbnail');
            $this->assertStringStartsWith('storage/templates/'.$key.'/thumbnails/', $card, $key.': its card shows its own picture');
            $this->assertTrue(Storage::disk('public')->exists(substr($card, strlen('storage/'))));
        } else {
            $this->assertSame('images/templates/'.$key.'.png', $card);
        }
        $this->actingAs($this->owner);
        $forms = 0;
        $demo = '';
        foreach ($this->slugs($key) as $slug) {
            $html = $this->get('http://127.0.0.1/templates/'.$key.'/preview'.($slug === '' ? '' : '?page='.$slug))->assertOk()->getContent();
            $this->assertStringNotContainsString('action="/forms/', $html, $key.' '.$slug.': a demo never posts');
            $demo .= $html;
            $count = substr_count($html, 'data-sf-lead-form');
            $this->assertSame($count, preg_match_all('/data-sf-lead-form\s+data-sf-inert/', $html), $key.' '.$slug.': every demo form is inert');
            $forms += $count;
        }
        // The cards of sample projects open in the demo too.
        $works = preg_match_all('#href="[^"]*preview\?[^"]*page=(work%2Fsample-\d+|work/sample-\d+)"#', $demo, $m) ? array_unique($m[1]) : [];
        if (self::projectsIn($key)) {
            $this->assertNotEmpty($works, $key.': its project cards open');
        }
        foreach (array_slice($works, 0, 2) as $work) {
            $this->get('http://127.0.0.1/templates/'.$key.'/preview?page='.$work)->assertOk()->assertSee('Ask about this');
        }
        // A stay enquiry form (Hotel 2, Devdaar) needs a searched stay, which a demo page link does not carry.
        $this->assertSame(self::TEMPLATES[$key][1] - (in_array($key, ['hotel-2', 'devdaar'], true) ? 1 : 0), $forms, $key.': forms in the demo');
    }

    #[DataProvider('templates')]
    public function test_a_site_from_the_template_has_working_links_and_forms(string $key): void
    {
        [$kind, $expectedForms] = self::TEMPLATES[$key];
        $this->install($key);
        $site = $this->site($key, $kind);

        // No sample address is left: …@….example became the owner's email.
        [$theme, $pages] = $this->inTenant($site, fn () => [
            app(SiteThemeRepository::class)->readCurrentTenant()['published'],
            SitePage::query()->orderBy('sort_order')->get(),
        ]);
        $everything = json_encode([$theme, $pages->pluck('published')->all()]);
        $this->assertStringNotContainsString('.example', $everything, $key);
        $this->assertDoesNotMatchRegularExpression('/@your[a-z]+\.in/', $everything, $key.': pack sample emails are @….example');
        $this->assertStringContainsString('owner@brand.test', $everything);

        // Every page opens, and every link on it goes somewhere real.
        $host = 'http://'.$site->platform_host;
        $html = [];
        foreach ($pages as $page) {
            $html[$page->slug] = $this->get($host.'/'.$page->slug)->assertOk()->getContent();
        }
        $ids = array_map(fn (string $h) => array_flip($this->ids($h)), $html);
        foreach ($html as $slug => $page) {
            foreach ($this->links($page) as [$href, $text]) {
                $this->assertLinkWorks($key, $slug === '' ? 'home' : $slug, $href, $text, $host, $ids);
            }
        }

        // A button that opens a search ("Bedroom") finds something in the shop the site starts with.
        $searches = [];
        foreach ($html as $page) {
            foreach ($this->links($page) as [$href, $text]) {
                if (preg_match('#/search\?q=[^&]+#', $href, $m)) {
                    $searches[$m[0]] = $text;
                }
            }
        }
        foreach ($searches as $path => $text) {
            $this->assertStringContainsString('/products/', $this->get($host.$path)->assertOk()->getContent(), $key.': "'.$text.'" finds no product');
        }

        // A project's own page (a program, a car, a case study) leads back to its list and on to the form.
        $works = [];
        foreach ($html as $page) {
            foreach ($this->links($page) as [$href]) {
                $path = (string) parse_url($href, PHP_URL_PATH);
                if (str_starts_with($path, '/work/')) {
                    $works[$path] = true;
                }
            }
        }
        foreach (array_slice(array_keys($works), 0, 2) as $path) {
            $work = $this->get($host.$path)->assertOk()->getContent();
            foreach ($this->links($work) as [$href, $text]) {
                $this->assertLinkWorks($key, $path, $href, $text, $host, $ids);
            }
            $ask = array_values(array_filter($this->links($work), fn (array $l) => $l[1] === 'Ask about this'));
            $this->assertNotEmpty($ask, $key.' '.$path.': a button to the form');
            $this->assertStringContainsString('about=', $ask[0][0]);
        }

        // Every form posts to Leads; each message is kept and emailed to the owner.
        $sent = 0;
        foreach ($html as $slug => $page) {
            $url = $host.'/'.$slug;
            if (str_contains($page, 'sf-sec-enquiry')) {
                $url .= '?destination=Goa&check_in='.now('Asia/Kolkata')->addDays(4)->format('Y-m-d').'&check_out='.now('Asia/Kolkata')->addDays(6)->format('Y-m-d').'&guests=2&rooms=1';
                $page = $this->get($url)->assertOk()->getContent();
            }
            foreach ($this->forms($page) as $form) {
                $this->assertStringNotContainsString('data-sf-inert', $form['tag'], $key.': live forms send');
                $this->travel(5)->seconds();
                $input = ['_t' => $form['token'], 'email' => 'visitor'.$sent.'@client.test'];
                foreach (['name' => 'Ravi Kumar', 'phone' => '+91 98200 11111', 'message' => 'Hello from the '.$key.' test'] as $field => $value) {
                    if (str_contains($form['html'], 'name="'.$field.'"')) {
                        $input[$field] = $value;
                    }
                }
                $input += $form['hidden'];
                $this->from($url)->post($host.$form['action'], $input)->assertRedirect()->assertSessionHas('lead_sent', $form['section']);
                $this->travel(15)->seconds(); // stays under the 5-a-minute limit of the form route
                $sent++;
            }
        }
        $this->assertSame($expectedForms, $sent, $key.': forms on the published site');
        $leads = $this->inTenant($site, fn () => SiteLead::query()->get());
        $this->assertCount($expectedForms, $leads, $key.': every message is kept');
        Mail::assertSent(NewLead::class, $expectedForms);
        Mail::assertSent(NewLead::class, fn (NewLead $m) => $m->hasTo('owner@brand.test'));
        if ($key === 'hotel-2') {
            $this->assertSame('Goa', $leads->firstWhere('kind', 'enquiry')?->fields['Where']);
        }
        if ($key === 'noir-reserve') {
            $this->assertSame(['contact', 'signup'], $leads->pluck('kind')->sort()->values()->all());
        }

        // The owner finds them in the inbox.
        $this->actingAs($this->owner)->get('http://127.0.0.1/sites/'.$site->id.'/leads')->assertOk()
            ->assertSee($expectedForms.'<span class="sr-only"> new '.($expectedForms === 1 ? 'message' : 'messages').'</span>', false);
    }

    /** A visitor presses a card's button, sends the form, and the owner reads which home or class it was. */
    #[DataProvider('subjects')]
    public function test_what_a_button_is_about_reaches_the_owner(string $key, string $button, string $label, string $value, string $from = '/'): void
    {
        $this->install($key);
        $site = $this->site($key, self::TEMPLATES[$key][0]);
        $host = 'http://'.$site->platform_host;
        $links = array_column(array_map('array_reverse', $this->links($this->get($host.$from)->assertOk()->getContent())), 1, 0);
        $this->assertArrayHasKey($button, $links, implode(' | ', array_keys($links)));
        $url = str_starts_with($links[$button], $host) ? $links[$button] : $host.$links[$button];
        $form = $this->forms($this->get($url)->assertOk()->getContent())[0];
        // What the browser would send: the form's own hidden fields and the choice that is already picked.
        $picked = [];
        foreach (['service', 'option'] as $name) {
            $select = preg_match('/<select[^>]*name="'.$name.'".*?<\/select>/s', $form['html'], $m) ? $m[0] : '';
            if (preg_match('/<option value="([^"]+)" selected/', $select, $m)) {
                $picked[$name] = $m[1];
            }
        }
        $this->travel(5)->seconds();
        $this->from($url)->post($host.$form['action'], ['_t' => $form['token'], 'name' => 'Ravi Kumar', 'email' => 'ravi@client.test', 'phone' => '+91 98200 11111', 'message' => 'Please call me.'] + $picked + $form['hidden'])
            ->assertRedirect()->assertSessionHas('lead_sent', $form['section']);
        $this->assertSame($value, $this->inTenant($site, fn () => SiteLead::query()->sole()->fields)[$label] ?? null);
        Mail::assertSent(NewLead::class, fn (NewLead $m) => ($m->fields[$label] ?? null) === $value);
    }

    public static function subjects(): array
    {
        return [
            'a home' => ['chaukhat', 'Book a visit: Garden room for one', 'Asked about', 'Garden room for one, C-Scheme, Jaipur'],
            'a pot of biryani' => ['dum', 'Order this: Ghar wali', 'Which pot?', 'Ghar wali, three or four'],
            'a small course' => ['khulasa', 'Ask for a seat: Before you sign', 'What is it about?', 'Before you sign'],
            'disha' => ['disha', 'Ask this: North', 'Which part?', 'North'],
            'a class' => ['neem-tale', 'Ask about a seat: Class 6 to 8', 'Which class?', 'Class 6 to 8'],
            'a full leaf' => ['pattal', 'Ask for this: Full leaf', 'Which one?', 'Full leaf', '/functions'],
            'a bhajan evening, in Hindi' => ['katha-vachan', 'यह बुलाएँ: भजन संध्या', 'किसके लिए?', 'भजन संध्या'],
            'naam-ank' => ['naam-ank', 'Name a baby: A new baby', 'Whose name?', 'A name for a baby'],
            'a notice' => ['neem-tale', 'Open morning', 'What suits you?', 'The open morning'],
            'a cold pizza kit' => ['lakdi', 'Order this: Cold kit', 'Hot or cold?', 'Cold kit', '/take-home'],
            'a dinner at home' => ['chulha', 'Ask for a date: Dinner for eight', 'What is it about?', 'Dinner for eight'],
            'vyapaar-ank' => ['vyapaar-ank', 'Check a name: Is this the right name?', 'What do you need?', 'A company or brand name'],
            'a stylist' => ['jooda', 'Sit with Zoya: Zoya', 'With whom?', 'With Zoya'],
            'twenty-five burgers' => ['do-bun', 'Ask for this: Twenty-five', 'Which box?', 'Twenty-five', '/office-box'],
            'a doctor to speak' => ['dhadkan', 'Invite this talk: After sixty', 'Which talk?', 'After sixty'],
            'muhurat' => ['muhurat', 'Find our date: A wedding', 'What is the occasion?', 'A wedding'],
            'a bride' => ['jooda', 'Ask about bridal', 'What would you like?', 'Bridal'],
            'a kilo by the fire' => ['koyla', 'Keep it for me: One kilo', 'What shall we keep for you?', 'One kilo'],
            'a chair at a recording' => ['baatcheet', 'Keep me a chair: With a beekeeper', 'What is it about?', 'A chair at a live recording'],
            'chandni' => ['chandni', 'Save me a place: The full moon circle', 'What is it about?', 'The full moon circle'],
            'a trouble' => ['nabz', 'Ask for a visit: Teeth', 'What is it about?', 'Teeth'],
            'a month of tiffin' => ['roz', 'Start with this: A month', 'Which plan?', 'A month'],
            'sparsh' => ['sparsh', 'Ask for this: One hour', 'Which session?', 'One hour'],
            'a doctor' => ['nabz', 'Dr. Khan, skin', 'Which doctor?', 'Dr. Khan, skin'],
            'a signed book' => ['ank-guru', 'Ask for a copy: Nine at the Table', 'What would you like?', 'A signed book'],
            'a winter wedding menu' => ['pangat', 'Ask for this: Winter', 'What would you like?', 'Winter menu'],
            'a cake' => ['subah', 'Order this one: Chocolate drip', 'Which cake?', 'Chocolate drip'],
            'a tarot evening' => ['noor', 'Choose this: A long evening', 'What are you thinking of?', 'A long evening'],
            'a seat' => ['baithak', 'Ask for this seat: Sunday only', 'Which seat?', 'Sunday only'],
            'a truck at the office' => ['pahiya', 'Ask for this: An office lunch', 'What is it?', 'An office lunch', '/hire'],
            'a retreat' => ['saans', 'Ask about it: A week by the sea', 'Which one?', 'A week by the sea'],
            'a talk' => ['baithak', 'Offer a talk', 'Which seat?', 'I want to give a talk'],
            'a keynote' => ['manch', 'Ask for this talk: Say it on Tuesday', 'Which talk?', 'Say it on Tuesday'],
            'a packet of seeds' => ['gamla', 'Ask for a packet: Marigold mix', 'Asked about', 'Marigold mix'],
            'a photo walk' => ['safar', 'Come along: Mist for beginners', 'What is it about?', 'Mist for beginners'],
            'a course, from its own page' => ['riyaaz', 'Ask about this', 'Which course?', 'Tabla, from the first bol', '/work/tabla-from-the-first-bol'],
            'a kundli, in Hindi' => ['acharya', 'यह चाहिए: जन्म कुंडली', 'किसके लिए?', 'जन्म कुंडली'],
            'a trip' => ['nikal-pado', 'Ask for a place: Monsoon by train', 'What is it about?', 'Monsoon by train'],
            'a decision' => ['tara', 'Book this: One decision', 'Which session?', 'One decision'],
            'a shopkeeper at the accountant' => ['hisaab', 'This is me: I run a shop', 'Who are you?', 'I run a shop'],
            'a course seat' => ['vedang', 'Ask for a seat: Reading a chart slowly', 'What is it about?', 'Reading a chart slowly'],
            'one room at the interior designer' => ['naksha', 'Ask about one room: One room', 'What do you need?', 'One room'],
            'a warm switch' => ['mistri', 'Fix this: A switch is warm', 'What kind of trouble?', 'Electrical'],
        ];
    }

    // ── helpers ────────────────────────────────────────────────────────────────────────────

    private function assertLinkWorks(string $key, string $page, string $href, string $text, string $host, array $ids): void
    {
        $where = $key.' '.$page.' "'.$text.'" → '.$href;
        $this->assertNotSame('', $href, $where.': a link without an address');
        $this->assertNotSame('#', $href, $where.': a link to nowhere');
        if (str_starts_with($href, $host)) {
            $href = substr($href, strlen($host)) ?: '/';
        }
        if (preg_match('#^(https?:|mailto:|tel:|//)#i', $href)) {
            $this->assertDoesNotMatchRegularExpression('#^mailto:[^?]*@(your[a-z]+\.in|[a-z0-9.-]*\.example)\b#i', $href, $where.': sample email');

            return;
        }
        $path = (string) parse_url($href, PHP_URL_PATH);
        $fragment = (string) parse_url($href, PHP_URL_FRAGMENT);
        // A gallery picture opening full screen links to its own file (the site's media or demo art).
        if (preg_match('#\.(webp|jpe?g|png|gif|svg)$#i', $path)) {
            $this->assertMatchesRegularExpression('#^/(storage/sites/|images/demo/)#', $path, $where.': a picture link points at the site\'s own pictures');

            return;
        }
        if (str_starts_with($href, '#')) {
            $slug = $page === 'home' ? '' : $page;
        } else {
            $slug = trim($path, '/');
            $first = explode('/', $slug)[0];
            if (in_array($first, self::STORE_PATHS, true)) {
                return;
            }
            $this->assertArrayHasKey($slug, $ids, $where.': no such page');
        }
        if ($fragment !== '') {
            $this->assertArrayHasKey($fragment, $ids[$slug], $where.': no such section on '.($slug === '' ? 'home' : $slug));
        }
    }

    /** Imports the template's pack (built-in templates are in the database already). */
    private function install(string $key): void
    {
        if (is_dir(resource_path('template-packs/'.$key))) {
            $this->assertSame(0, Artisan::call('templates:import', ['keys' => [$key]]), Artisan::output());
        }
    }

    /** Whether the template lists projects whose titles open a page. */
    private static function projectsIn(string $key): bool
    {
        $pack = resource_path('template-packs/'.$key.'/template.json');

        return str_contains((string) file_get_contents(is_file($pack) ? $pack : resource_path('templates/'.$key.'.json')), '"type": "projects"');
    }

    /** Page slugs of the template's preset, in order. */
    private function slugs(string $key): array
    {
        $file = is_dir(resource_path('template-packs/'.$key))
            ? json_decode((string) file_get_contents(resource_path('template-packs/'.$key.'/template.json')), true)['preset']
            : json_decode((string) file_get_contents(resource_path('templates/'.$key.'.json')), true);

        return array_map(fn (array $p) => (string) $p['slug'], $file['pages']);
    }

    private function site(string $key, string $kind): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, [
            'store_name' => 'Brand', 'domain' => 'tf-'.substr(md5($key), 0, 10), 'template_key' => $key,
        ], $kind);
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();
        $site = Tenant::query()->findOrFail($tenant->id);
        $this->actingAs($this->owner)->postJson('http://127.0.0.1/sites/'.$site->id.'/editor/publish')->assertOk();
        auth()->logout();

        return $site;
    }

    /** @return list<string> */
    private function ids(string $html): array
    {
        preg_match_all('/\sid="([^"]+)"/', $html, $m);

        return $m[1];
    }

    /** Links in the page's header, main content and footer. @return list<array{0: string, 1: string}> */
    private function links(string $html): array
    {
        $xp = $this->xpath($html);
        $links = [];
        foreach ($xp->query('//header//a | //main//a | //footer//a | //*[contains(@class, "sf-announce")]//a') as $a) {
            $links[] = [$a->hasAttribute('href') ? $a->getAttribute('href') : '', trim((string) preg_replace('/\s+/', ' ', $a->textContent))];
        }

        return $links;
    }

    /** Live site forms on a page. @return list<array{action: string, section: string, token: string, tag: string, html: string, hidden: array}> */
    private function forms(string $html): array
    {
        $xp = $this->xpath($html);
        $forms = [];
        foreach ($xp->query('//form[@data-sf-lead-form]') as $form) {
            $action = $form->getAttribute('action');
            $this->assertMatchesRegularExpression('#^/forms/\d+/[A-Za-z0-9_-]+$#', $action);
            $hidden = [];
            foreach ($xp->query('.//input[@type="hidden"]', $form) as $input) {
                $hidden[$input->getAttribute('name')] = $input->getAttribute('value');
            }
            $markup = $form->ownerDocument->saveHTML($form);
            $forms[] = [
                'action' => $action, 'section' => explode('/', $action)[3], 'token' => $hidden['_t'] ?? '',
                'tag' => substr($markup, 0, (int) strpos($markup, '>') + 1), 'html' => $markup,
                'hidden' => array_diff_key($hidden, ['_t' => 1, '_token' => 1]),
            ];
        }

        return $forms;
    }

    private function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    private function inTenant(Tenant $site, callable $callback): mixed
    {
        tenancy()->initialize($site);
        try {
            return $callback();
        } finally {
            tenancy()->end();
        }
    }
}
