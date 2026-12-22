<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\PlatformSettingsRepository;
use App\Repositories\SitePageRepository;
use App\Services\EditorAiPlanner;
use App\Services\EditorAiSettings;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Mockery;
use Tests\TestCase;

final class EditorAiPlannerTest extends TestCase
{
    public function test_it_only_sends_submitted_text_and_resolves_the_target_on_this_site(): void
    {
        $settings = Mockery::mock(PlatformSettingsRepository::class);
        $settings->shouldReceive('read')->with('editor_ai')->andReturn([
            'enabled' => true, 'consent' => true, 'model' => 'gpt-4.1-mini',
            'encrypted_api_key' => Crypt::encryptString('test-secret'),
        ]);
        $pages = Mockery::mock(SitePageRepository::class);
        $pages->shouldReceive('snapshot')->once()->andReturn(['pages' => collect([
            (object) ['id' => 7, 'title' => 'Blogs', 'slug' => 'blogs'],
        ])]);
        Http::fake(['api.openai.com/*' => Http::response([
            'status' => 'completed', 'output' => [['content' => [[
                'type' => 'output_text', 'text' => json_encode([
                    'action' => 'add_header_link', 'label' => 'Blogs',
                    'target_page' => 'Blogs', 'reply' => 'Add a Blogs link.',
                ], JSON_THROW_ON_ERROR),
            ]]]],
        ])]);
        $actor = new class extends User {
            public function can($abilities, $arguments = []): bool { return true; }
        };
        $site = new Tenant();
        $site->id = 'cfc15e78-327c-4f49-a65d-34469ca5179a';

        $result = (new EditorAiPlanner(new EditorAiSettings($settings), $pages))
            ->plan($actor, $site, 'Add Blogs to my header');

        $this->assertSame('add_header_link', $result['action']);
        $this->assertSame(7, $result['page_id']);
        Http::assertSent(fn ($request) => $request['input'] === 'Add Blogs to my header'
            && $request['store'] === false && $request->url() === 'https://api.openai.com/v1/responses');
    }

    public function test_it_does_not_accept_an_unmatched_page_from_the_model(): void
    {
        $settings = Mockery::mock(PlatformSettingsRepository::class);
        $settings->shouldReceive('read')->andReturn([
            'enabled' => true, 'consent' => true, 'model' => 'gpt-4.1-mini',
            'encrypted_api_key' => Crypt::encryptString('test-secret'),
        ]);
        $pages = Mockery::mock(SitePageRepository::class);
        $pages->shouldReceive('snapshot')->andReturn(['pages' => collect([(object) [
            'id' => 7, 'title' => 'Blogs', 'slug' => 'blogs',
        ]])]);
        Http::fake(['api.openai.com/*' => Http::response([
            'status' => 'completed', 'output' => [['content' => [[
                'type' => 'output_text', 'text' => '{"action":"add_header_link","label":"Private","target_page":"Other site","reply":"Add it."}',
            ]]]],
        ])]);
        $actor = new class extends User {
            public function can($abilities, $arguments = []): bool { return true; }
        };
        $site = new Tenant();
        $site->id = 'cfc15e78-327c-4f49-a65d-34469ca5179a';

        $result = (new EditorAiPlanner(new EditorAiSettings($settings), $pages))
            ->plan($actor, $site, 'Add a link');

        $this->assertSame('add_header_link', $result['action']);
        $this->assertNull($result['page_id']);
    }
}
