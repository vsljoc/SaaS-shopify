<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Models\Tenant;
use App\Models\User;
use App\Repositories\SitePageRepository;
use App\Services\Ai\AiGateway;
use App\Services\EditorAiPlanner;
use Mockery;
use Tests\TestCase;

final class EditorAiPlannerTest extends TestCase
{
    public function test_it_resolves_the_model_target_only_against_this_site(): void
    {
        $this->assertSame(7, $this->plan('Blogs')['page_id']);
    }

    public function test_it_does_not_accept_an_unmatched_page(): void
    {
        $this->assertNull($this->plan('Another site')['page_id']);
    }

    private function plan(string $target): array
    {
        $actor = new class extends User
        {
            public function can($abilities, $arguments = []): bool
            {
                return true;
            }
        };
        $site = new Tenant;
        $site->id = 'cfc15e78-327c-4f49-a65d-34469ca5179a';
        $gateway = Mockery::mock(AiGateway::class);
        $gateway->shouldReceive('plan')->once()->with($actor, $site, 'Add Blogs', 'request-key')->andReturn([
            'action' => 'add_header_link', 'label' => 'Blogs', 'target_page' => $target, 'reply' => 'Review the link.',
        ]);
        $pages = Mockery::mock(SitePageRepository::class);
        $pages->shouldReceive('snapshot')->once()->with($site)->andReturn(['pages' => collect([(object) ['id' => 7, 'title' => 'Blogs', 'slug' => 'blogs']])]);

        return (new EditorAiPlanner($gateway, $pages))->plan($actor, $site, 'Add Blogs', 'request-key');
    }
}
