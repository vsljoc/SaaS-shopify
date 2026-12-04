<?php

namespace Tests\Feature;

use App\Models\Tenant;
use App\Models\Tenant\SitePage;
use App\Models\User;
use App\Site\Fonts;
use App\Site\Sections\Registry;
use App\Site\Sections\SectionStyle;
use App\Site\SectionWalker;
use App\Support\RichText;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Modules\Tanent\Jobs\ProvisionTenant;
use Modules\Tanent\Services\TenantServiceInterface;
use Tests\TestCase;

/**
 * Design controls (design/notes/STYLE.md): the section style document, how it renders, site
 * style on the theme, pictures used as backgrounds, and the rich-text allowlist.
 */
class SectionStyleTest extends TestCase
{
    private array $schemas = [];

    private User $owner;

    private string $diskRoot;

    public function test_a_style_is_normalised_and_defaults_are_dropped(): void
    {
        $image = static fn (mixed $v): int|string|null => is_int($v) && $v > 0 ? $v : null;
        [$style, $errors] = (new SectionStyle)->validate([
            'background' => ['type' => 'gradient', 'gradient' => ['from' => '#1A2B3C', 'to' => '#ffffff', 'angle' => '90', 'kind' => 'linear']],
            'text' => ['color' => 'auto', 'heading' => '', 'align' => 'center'],
            'type' => ['heading_font' => 'playfair-display', 'heading_size' => 72.4, 'heading_weight' => 640, 'body_size' => ''],
            'spacing' => ['top' => 0, 'width' => 'narrow'],
            'visibility' => ['phone' => false, 'tablet' => true, 'desktop' => true],
        ], $image);
        $this->assertSame([], $errors);
        $this->assertSame([
            'background' => ['type' => 'gradient', 'gradient' => ['from' => '#1a2b3c', 'to' => '#ffffff', 'angle' => 90, 'kind' => 'linear']],
            'text' => ['align' => 'center'],
            'type' => ['heading_font' => 'playfair-display', 'heading_size' => 72, 'heading_weight' => 600],
            'spacing' => ['top' => 0, 'width' => 'narrow'],
            'visibility' => ['phone' => false],
        ], $style);

        [, $errors] = (new SectionStyle)->validate([
            'background' => ['type' => 'color', 'color' => 'red'],
            'type' => ['heading_font' => 'comic-sans', 'heading_size' => 400],
            'spacing' => ['top' => -5],
            'visibility' => ['phone' => false, 'tablet' => false, 'desktop' => false],
        ], $image);
        $this->assertSame(['background.color', 'type.heading_font', 'type.heading_size', 'spacing.top', 'visibility'], array_keys($errors));

        // The header is sticky: only a background colour, no pictures or gradients.
        [, $errors] = (new SectionStyle)->validate(['background' => ['type' => 'image', 'image' => 4]], $image, header: true);
        $this->assertArrayHasKey('background.type', $errors);
        $this->assertSame([[], []], (new SectionStyle)->validate(null, $image));
    }

    public function test_style_attributes_follow_the_contract_table(): void
    {
        $image = static fn (mixed $v): ?array => $v === 7 ? ['url' => 'https://cdn.example/a b".webp'] : null;
        $out = SectionStyle::attributes([
            'background' => ['type' => 'image', 'image' => 7, 'size' => 'cover', 'position' => 'top', 'fixed' => true, 'overlay' => ['color' => '#102030', 'opacity' => 55]],
            'text' => ['heading' => '#ffeecc', 'accent' => '#f5d76e', 'align' => 'center'],
            'type' => ['heading_font' => 'fraunces', 'heading_size' => 64, 'heading_case' => 'upper', 'heading_spacing' => -2, 'line_height' => 150],
            'spacing' => ['top' => 120, 'bottom' => 40, 'width' => 'wide', 'radius' => 12],
            'visibility' => ['desktop' => false],
        ], $image);
        $this->assertSame(['sf-sx--bg', 'sf-sx--img', 'sf-sx--fixed', 'sf-sx--ink', 'sf-sx--hc', 'sf-sx--align-center', 'sf-sx--hs', 'sf-sx--lh', 'sf-sx--pt', 'sf-sx--pb', 'sf-sx--w-wide', 'sf-sx--hide-desktop'], $out['classes']);
        $this->assertSame([
            '--sx-bg' => 'url("https://cdn.example/a b.webp")', '--sx-bg-size' => 'cover', '--sx-bg-pos' => 'top',
            '--sx-overlay' => 'rgba(16,32,48,0.55)', '--canvas' => '#102030', '--ink' => '#ffffff',
            '--sx-heading' => '#ffeecc', '--accent' => '#f5d76e', '--accent-ink' => '#111111',
            '--font-display' => Fonts::stack('fraunces'), '--sx-h' => '64px', '--display-case' => 'uppercase',
            '--display-track' => '-0.02em', '--sx-lh' => '1.5', '--sx-pt' => '120px', '--sx-pb' => '40px', '--radius' => '12px',
        ], $out['vars']);
        $this->assertSame(['fraunces'], $out['fonts']);

        // A light colour keeps the template's text colour; a dark one turns text white.
        $this->assertNotContains('sf-sx--ink', SectionStyle::attributes(['background' => ['type' => 'color', 'color' => '#fff8e7']], $image)['classes']);
        $this->assertSame('#ffffff', SectionStyle::attributes(['background' => ['type' => 'color', 'color' => '#1b1b1b']], $image)['vars']['--ink']);
        $this->assertStringContainsString('family=Fraunces', (string) Fonts::url(['fraunces', 'nope']));
    }

    public function test_rich_text_keeps_formatting_but_not_unsafe_styles(): void
    {
        $html = RichText::clean('<p style="text-align:center;position:fixed">A <span style="color:#c0392b;font-size:300px">big</span> <span style="font-size:1.75em;background-color:#fff3a0">huge</span> <u>u</u> <s>s</s></p><h4>Small heading</h4><blockquote>Quote</blockquote><span style="background-image:url(x)">x</span><img src=x onerror=alert(1)>');
        $this->assertSame('<p style="text-align:center">A <span style="color:#c0392b">big</span> <span style="font-size:1.75em;background-color:#fff3a0">huge</span> <u>u</u> <s>s</s></p><h4>Small heading</h4><blockquote>Quote</blockquote><span>x</span>', $html);
    }

    public function test_owner_styles_sections_and_the_site_and_the_live_site_shows_it(): void
    {
        $this->database();
        $site = $this->provisioned('styled-shop');
        $this->actingAs($this->owner);
        $base = 'http://127.0.0.1/sites/'.$site->id;
        $picture = $this->post($base.'/media', ['file' => UploadedFile::fake()->createWithContent('field.jpg', $this->jpeg(1600, 900))], ['Accept' => 'application/json'])
            ->assertCreated()->json();
        $mediaId = (int) ($picture['id'] ?? $picture['media']['id']);
        $home = $this->inTenant($site, fn () => SitePage::query()->where('kind', 'home')->sole());

        $hero = app(Registry::class)->make('hero');
        $hero['settings']['heading'] = 'Styled by the owner';
        $bad = $hero + ['style' => ['background' => ['type' => 'color', 'color' => 'blue']]];
        $this->putJson($base.'/editor/pages/'.$home->id, ['sections' => [$bad]])
            ->assertStatus(422)->assertJsonValidationErrors('sections.0.style.background.color');
        $foreign = $hero + ['style' => ['background' => ['type' => 'image', 'image' => 999999]]];
        $this->putJson($base.'/editor/pages/'.$home->id, ['sections' => [$foreign]])->assertStatus(422);

        $hero['style'] = [
            'background' => ['type' => 'image', 'image' => $mediaId, 'overlay' => ['color' => '#000000', 'opacity' => 50]],
            'type' => ['heading_font' => 'playfair-display', 'heading_size' => 80],
            'spacing' => ['top' => 160],
            'visibility' => ['phone' => false],
        ];
        $text = app(Registry::class)->make('rich-text');
        $text['settings']['body'] = '<p style="text-align:center">Hello <span style="color:#aa2200">there</span></p>';
        $saved = $this->putJson($base.'/editor/pages/'.$home->id, ['sections' => [$hero, $text]])->assertOk();
        $stored = $this->getJson($base.'/editor/pages/'.$home->id)->json('sections');
        $this->assertSame($mediaId, $stored[0]['style']['background']['image']);
        $this->assertArrayNotHasKey('style', $stored[1]);

        // A picture used only as a background is in use.
        $this->deleteJson($base.'/media/'.$mediaId)->assertStatus(409);

        // Site style on the theme.
        $this->putJson($base.'/editor/theme', ['style' => ['palette' => ['canvas' => '#fffaf0', 'ink' => '#1d1d1d', 'accent' => '#8a1c2b', 'surface' => '#ffffff'], 'body_font' => 'mukta', 'button' => 'pill']])
            ->assertOk()->assertJsonPath('theme.style.button', 'pill');
        $this->putJson($base.'/editor/theme', ['style' => ['heading_font' => 'wingdings']])
            ->assertStatus(422)->assertJsonValidationErrors('style.heading_font');

        // The editor wraps every section, styled or not, for live restyling.
        $preview = $this->get($base.'/preview/'.$home->id.'?editing=1')->assertOk()->getContent();
        foreach ([$hero['id'], $text['id']] as $id) {
            $this->assertMatchesRegularExpression('/data-section-id="'.preg_quote($id, '/').'"[^>]*><div class="sf-sx/', $preview);
        }

        $this->postJson($base.'/editor/publish')->assertOk();
        $live = $this->get('http://'.$site->platform_host.'/')->assertOk()->getContent();
        $this->assertStringContainsString('class="sf-sx sf-sx--bg sf-sx--img sf-sx--ink sf-sx--hs sf-sx--pt sf-sx--hide-phone"', $live);
        $this->assertStringContainsString('--sx-h:80px', $live);
        $this->assertStringContainsString('family=Playfair+Display', $live);
        $this->assertStringContainsString('family=Mukta', $live);
        $this->assertStringContainsString('class="sf-btn-pill"', $live);
        $this->assertStringContainsString('--accent:#8a1c2b', $live);
        $this->assertStringContainsString('<span style="color:#aa2200">there</span>', $live);
        // Unstyled sections are not wrapped on the live site.
        $this->assertSame(1, substr_count($live, 'class="sf-sx'));
    }

    public function test_background_pictures_travel_with_presets_like_image_fields(): void
    {
        $walker = app(SectionWalker::class);
        $hero = app(Registry::class)->make('hero');
        $hero['style'] = ['background' => ['type' => 'image', 'image' => 12], 'spacing' => ['top' => 40]];
        $this->assertSame(['sections.0.style.background.image' => 12], $walker->mediaIds([$hero]));
        $mapped = $walker->mapValues([$hero], static fn ($field, $value) => $field->type === 'image' && $value === 12 ? 'asset:m12' : $value);
        $this->assertSame('asset:m12', $mapped[0]['style']['background']['image']);
        // A picture that cannot travel takes its background with it, and keeps the rest.
        $dropped = $walker->mapValues([$hero], static fn ($field, $value) => $field->type === 'image' ? null : $value);
        $this->assertSame(['spacing' => ['top' => 40]], $dropped[0]['style']);
    }

    protected function tearDown(): void
    {
        try {
            tenancy()->end();
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if (isset($this->diskRoot)) {
                File::deleteDirectory($this->diskRoot);
            }
        } finally {
            parent::tearDown();
        }
    }

    private function database(): void
    {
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
        $this->owner = User::factory()->create(['role' => 'admin', 'city' => 'A', 'state' => 'B', 'country' => 'C', 'postal_code' => '123456']);
        $this->diskRoot = storage_path('framework/testing/disks/style-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->withoutVite();
    }

    private function provisioned(string $slug): Tenant
    {
        $tenant = app(TenantServiceInterface::class)->createTenant($this->owner, ['store_name' => 'Styled', 'domain' => $slug, 'template_key' => 'ecommerce-modern-store'], 'ecommerce');
        $this->schemas[] = $tenant->schema_name;
        (new ProvisionTenant($tenant->id))->handle();

        return Tenant::query()->findOrFail($tenant->id);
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

    private function jpeg(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 40, 90, 60));
        ob_start();
        imagejpeg($image, null, 85);
        $bytes = (string) ob_get_clean();
        imagedestroy($image);

        return $bytes;
    }
}
