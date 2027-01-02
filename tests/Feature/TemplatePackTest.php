<?php

namespace Tests\Feature;

use App\Models\SiteTemplate;
use App\Models\SiteTemplateVersion;
use App\Models\User;
use App\Services\TemplatePackService;
use App\Services\TemplateReleaseService;
use App\Site\TemplateRegistry;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Template packs (design/notes/TEMPLATES.md §6): a released template exported to files and
 * imported on another install as a release. Same disposable PostgreSQL setup as SiteTemplateTest.
 */
class TemplatePackTest extends TestCase
{
    private array $schemas = [];

    private string $diskRoot = '';

    private string $packs = '';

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
        $this->diskRoot = storage_path('framework/testing/disks/packs-'.bin2hex(random_bytes(6)));
        config(['filesystems.disks.public.root' => $this->diskRoot]);
        Storage::forgetDisk('public');
        $this->packs = storage_path('framework/testing/packs-'.bin2hex(random_bytes(6)));
    }

    protected function tearDown(): void
    {
        try {
            foreach (array_reverse($this->schemas) as $schema) {
                DB::statement('drop schema if exists '.$schema.' cascade');
            }
            if ($this->diskRoot !== '') {
                File::deleteDirectory($this->diskRoot);
            }
            if ($this->packs !== '') {
                File::deleteDirectory($this->packs);
            }
        } finally {
            parent::tearDown();
        }
    }

    /** A released template "trail-notes" whose hero uses one picture stored at two widths. */
    private function released(): SiteTemplate
    {
        $preset = json_decode((string) file_get_contents(resource_path('templates/dynamic-business-professional.json')), true);
        foreach ($preset['pages'][0]['sections'] as $i => $section) {
            if ($section['type'] === 'hero') {
                $preset['pages'][0]['sections'][$i]['settings']['image'] = 'asset:m1';
                break;
            }
        }
        $disk = Storage::disk('public');
        $disk->put('templates/trail-notes/v3/m1-400.webp', 'small');
        $disk->put('templates/trail-notes/v3/m1-800.webp', 'large');
        $preset['assets'] = ['m1' => [
            'path' => 'templates/trail-notes/v3/m1-800.webp', 'alt' => 'A trail', 'mime' => 'image/webp', 'width' => 800, 'height' => 600, 'bytes' => 5,
            'widths' => ['400' => 'templates/trail-notes/v3/m1-400.webp', '800' => 'templates/trail-notes/v3/m1-800.webp'],
        ]];
        $preset['samples'] = ['products' => [], 'projects' => [['title' => 'Ridge walk', 'summary' => 'A day out.', 'image' => 'asset:m1']]];

        return SiteTemplate::query()->create([
            'key' => 'trail-notes', 'kind' => 'dynamic_website', 'name' => 'Trail Notes', 'description' => 'Walks.',
            'style' => 'dynamic-business-professional', 'palette' => null, 'status' => 'published', 'version' => 3,
            'preset' => $preset, 'based_on' => 'dynamic-business-professional', 'sort_order' => 40, 'builtin' => false,
        ]);
    }

    public function test_a_release_round_trips_through_a_pack(): void
    {
        $this->released();
        $this->assertSame(0, Artisan::call('templates:export', ['keys' => ['trail-notes'], '--path' => $this->packs]), Artisan::output());

        $folder = $this->packs.'/trail-notes';
        $pack = json_decode((string) file_get_contents($folder.'/template.json'), true);
        $this->assertSame(1, $pack['format']);
        $this->assertSame(3, $pack['version']);
        $this->assertSame('assets/m1-800.webp', $pack['preset']['assets']['m1']['path']);
        $this->assertSame(['400' => 'assets/m1-400.webp', '800' => 'assets/m1-800.webp'], $pack['preset']['assets']['m1']['widths']);
        $this->assertSame('small', file_get_contents($folder.'/assets/m1-400.webp'));

        // Another install: no row, no pictures.
        SiteTemplate::query()->where('key', 'trail-notes')->delete();
        File::deleteDirectory($this->diskRoot);

        $this->assertSame(0, Artisan::call('templates:import', ['keys' => ['trail-notes'], '--path' => $this->packs]), Artisan::output());
        $row = SiteTemplate::query()->where('key', 'trail-notes')->firstOrFail();
        $this->assertSame([1, 'published', 'Trail Notes', 40], [$row->version, $row->status, $row->name, $row->sort_order]);
        $this->assertSame('templates/trail-notes/v1/m1-800.webp', $row->preset['assets']['m1']['path']);
        $this->assertSame('large', Storage::disk('public')->get('templates/trail-notes/v1/m1-800.webp'));
        $this->assertSame('asset:m1', $row->preset['samples']['projects'][0]['image']);
        $this->assertSame(1, SiteTemplateVersion::query()->where('template_id', $row->id)->count());
        $this->assertArrayHasKey('trail-notes', app(TemplateRegistry::class)->allFor('dynamic_website'));

        // Importing again changes nothing unless asked to; --replace releases the next version.
        $this->assertSame(1, Artisan::call('templates:import', ['keys' => ['trail-notes'], '--path' => $this->packs]));
        $this->assertStringContainsString('--replace', Artisan::output());
        $this->assertSame(0, Artisan::call('templates:import', ['keys' => ['trail-notes'], '--path' => $this->packs, '--replace' => true]), Artisan::output());
        $this->assertSame(2, $row->fresh()->version);
        $this->assertTrue(Storage::disk('public')->exists('templates/trail-notes/v2/m1-400.webp'));
    }

    public function test_missing_packs_are_added_and_templates_already_here_are_left_alone(): void
    {
        $this->released();
        app(TemplatePackService::class)->export('trail-notes', $this->packs);
        $pack = json_decode((string) file_get_contents($this->packs.'/trail-notes/template.json'), true);
        $add = function (string $key, array $changes) use ($pack): void {
            File::copyDirectory($this->packs.'/trail-notes', $this->packs.'/'.$key);
            File::put($this->packs.'/'.$key.'/template.json', json_encode(['key' => $key] + $changes + $pack));
        };
        $add('hill-notes', []);
        $add('food-notes', ['category' => 'food']);
        $add('broken-notes', ['style' => 'no-such-style']);
        SiteTemplate::query()->where('key', 'trail-notes')->update(['status' => 'hidden', 'name' => 'Renamed here']);

        // One pack that cannot be added is reported and does not stop the others.
        $this->assertSame(1, Artisan::call('templates:import', ['--missing' => true, '--path' => $this->packs]));
        $this->assertStringContainsString('2 of 3 template packs imported.', Artisan::output());
        $added = SiteTemplate::query()->where('key', 'hill-notes')->firstOrFail();
        $this->assertSame(['published', 1, 'websites'], [$added->status, $added->version, $added->templateCategory?->slug]);
        $this->assertSame('food', SiteTemplate::query()->where('key', 'food-notes')->firstOrFail()->templateCategory?->slug);
        $this->assertFalse(SiteTemplate::query()->where('key', 'broken-notes')->exists());
        $kept = SiteTemplate::query()->where('key', 'trail-notes')->firstOrFail();
        $this->assertSame(['hidden', 3, 'Renamed here'], [$kept->status, $kept->version, $kept->name]);

        // The next release finds nothing to do.
        File::deleteDirectory($this->packs.'/broken-notes');
        $this->assertSame(0, Artisan::call('templates:import', ['--missing' => true, '--path' => $this->packs]));
        $this->assertStringContainsString('already here', Artisan::output());
        $this->assertSame(1, $added->fresh()->version);

        // Without names or --missing nothing is imported, and the two options do not go together.
        $this->assertSame(1, Artisan::call('templates:import', ['--path' => $this->packs]));
        $this->assertSame(1, Artisan::call('templates:import', ['--missing' => true, '--replace' => true, '--path' => $this->packs]));
        $this->assertSame(1, $added->fresh()->version);
    }

    public function test_templates_imported_before_get_a_category_once(): void
    {
        $own = $this->released(); // made in the console: no category by choice
        app(TemplatePackService::class)->export('trail-notes', $this->packs);
        $own->delete();
        app(TemplatePackService::class)->import($this->packs.'/trail-notes');
        $imported = SiteTemplate::query()->where('key', 'trail-notes')->firstOrFail();
        $imported->forceFill(['template_category_id' => null])->save();
        $own = SiteTemplate::query()->create(['key' => 'own-notes', 'kind' => 'dynamic_website', 'name' => 'Own', 'style' => 'dynamic-business-professional', 'status' => 'published']);

        (require database_path('migrations/2027_02_01_000001_give_imported_templates_a_category.php'))->up();

        $this->assertSame('websites', $imported->fresh()->templateCategory?->slug);
        $this->assertNull($own->fresh()->template_category_id);

        // Every pack in the repo names a category that exists.
        $slugs = DB::table('template_categories')->pluck('slug')->all();
        foreach (File::glob(resource_path('template-packs/*/template.json')) as $file) {
            $this->assertContains(json_decode((string) file_get_contents($file), true)['category'] ?? null, $slugs, $file);
        }
    }

    public function test_a_pack_cannot_reach_outside_its_folder_or_replace_built_in_templates(): void
    {
        $this->released();
        app(TemplatePackService::class)->export('trail-notes', $this->packs);
        $file = $this->packs.'/trail-notes/template.json';
        $pack = json_decode((string) file_get_contents($file), true);

        // A picture path that climbs out of the pack is dropped, not followed.
        File::put($this->diskRoot.'/secret.txt', 'secret');
        $pack['preset']['assets']['m2'] = ['path' => 'assets/../../../secret.txt', 'widths' => []];
        File::put($file, json_encode($pack));
        SiteTemplate::query()->where('key', 'trail-notes')->delete();
        app(TemplatePackService::class)->import($this->packs.'/trail-notes');
        $row = SiteTemplate::query()->where('key', 'trail-notes')->firstOrFail();
        $this->assertSame(['m1'], array_keys($row->preset['assets']));
        $this->assertSame(['m1-400.webp', 'm1-800.webp'], collect(Storage::disk('public')->files('templates/trail-notes/v1'))->map(fn ($f) => basename($f))->sort()->values()->all());

        // The key must match the folder; built-in templates are never replaced.
        File::copyDirectory($this->packs.'/trail-notes', $this->packs.'/other-name');
        try {
            app(TemplatePackService::class)->import($this->packs.'/other-name');
            $this->fail('A pack whose key does not match its folder was imported.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('match its folder', $e->getMessage());
        }
        $pack['key'] = 'dynamic-business-professional';
        File::ensureDirectoryExists($this->packs.'/dynamic-business-professional');
        File::put($this->packs.'/dynamic-business-professional/template.json', json_encode($pack));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('built in');
        app(TemplatePackService::class)->import($this->packs.'/dynamic-business-professional', null, true);
    }

    /** Rule (TEMPLATES.md §7): neither a pack nor a console release may show an app view. */
    public function test_a_template_with_an_app_view_is_refused(): void
    {
        $row = $this->released();
        app(TemplatePackService::class)->export('trail-notes', $this->packs);
        $file = $this->packs.'/trail-notes/template.json';
        $pack = json_decode((string) file_get_contents($file), true);
        $pack['preset']['theme']['sections']['footer']['settings']['app_ios'] = ['kind' => 'url', 'page' => null, 'url' => 'https://apps.apple.com/app/id1'];
        File::put($file, json_encode($pack));
        try {
            app(TemplatePackService::class)->import($this->packs.'/trail-notes', null, true);
            $this->fail('A pack with an app store button was imported.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('app view', $e->getMessage());
        }

        $preset = $row->preset;
        $preset['pages'][0]['sections'][] = ['id' => 'app', 'type' => 'app-banner', 'settings' => ['heading' => 'Our app'], 'blocks' => []];
        $actor = User::factory()->create();
        SiteTemplateVersion::query()->create(['template_id' => $row->id, 'version' => 2, 'preset' => $preset, 'note' => '', 'created_at' => now()]);
        Gate::before(fn () => true);
        try {
            app(TemplateReleaseService::class)->restore($actor, $row, 2);
            $this->fail('A release with an app banner was stored.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('app banner section', $e->errors()['release'][0]);
        }
        $this->assertSame(3, $row->fresh()->version);
    }
}
