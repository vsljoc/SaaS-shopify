<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Ai\KnowledgeService;
use App\Services\Ai\OkfDocument;
use App\Services\Ai\WidgetDeployments;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\MakesSites;
use Tests\TestCase;

class AiKnowledgeTest extends TestCase
{
    use MakesSites;

    private User $owner;

    private object $workspace;

    private AiCredits $credits;

    private KnowledgeService $knowledge;

    private string $planId;

    private string $assistantId;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'tenancy.database.central_connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
        Schema::create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email')->unique();
            $t->string('password');
            $t->string('role');
            $t->timestamp('email_verified_at')->nullable();
            $t->timestamps();
        });
        Schema::create('workspaces', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('owner_id');
            $t->unsignedBigInteger('account_user_id')->nullable()->unique(); $t->uuid('merged_into')->nullable();
            $t->string('name');
            $t->timestamps();
        });
        Schema::create('workspace_memberships', function (Blueprint $t) {
            $t->id();
            $t->uuid('workspace_id');
            $t->foreignId('user_id');
            $t->string('role');
            $t->timestamps();
            $t->unique(['workspace_id', 'user_id']);
        });
        Schema::create('platform_settings', function (Blueprint $t) {
            $t->string('key')->primary();
            $t->text('value');
            $t->unsignedBigInteger('updated_by')->nullable();
            $t->timestamps();
        });
        (require database_path('migrations/2026_12_22_000001_create_ai_platform_tables.php'))->up();
        (require database_path('migrations/2026_12_20_000002_create_wallet_tables.php'))->up();
        (require database_path('migrations/2026_11_30_000005_create_billing_foundation.php'))->up();
        (require database_path('migrations/2027_01_13_000001_create_billing_addons.php'))->up();
        (require database_path('migrations/2026_12_23_000001_create_ai_assistants_and_grants.php'))->up();
        (require database_path('migrations/2026_12_23_000003_add_ai_playground.php'))->up();
        (require database_path('migrations/2026_12_23_000004_create_ai_deployments.php'))->up();
        $this->owner = User::create(['name' => 'Owner', 'email' => 'owner@example.test', 'password' => 'password', 'role' => 'super_admin']);
        $this->owner->forceFill(['email_verified_at' => now()])->save();
        $this->credits = app(AiCredits::class);
        $this->workspace = $this->credits->workspace($this->owner);
        Http::preventStrayRequests();
        (require database_path('migrations/2026_12_23_000002_create_ai_knowledge.php'))->up();
        (require database_path('migrations/2026_12_28_000001_create_ai_web_chats.php'))->up();
        (require database_path('migrations/2027_01_01_000001_add_chat_teams_hours_alerts.php'))->up();
        (require database_path('migrations/2027_01_02_000001_add_chat_booking_and_presence.php'))->up();
        (require database_path('migrations/2027_01_03_000001_add_chat_cost_control.php'))->up();
        (require database_path('migrations/2026_12_24_000001_create_calendar_tables.php'))->up();
        (require database_path('migrations/2027_01_04_000001_add_booking_page_hours_and_sites.php'))->up();
        (require database_path('migrations/2027_01_04_000002_add_chat_site_and_schedule.php'))->up();
        (require database_path('migrations/2027_01_05_000001_add_chatbot_settings.php'))->up();
        $this->createSitesTable();
        $this->owner->forceFill(['role' => 'customer_owner'])->save();
        $this->planId = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $this->planId, 'code' => 'knowledge-test', 'name' => 'Knowledge', 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['ai.assistants' => 3, 'ai.sources' => 10, 'ai.knowledge_bytes' => 25000000] as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $this->planId, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'plan_id' => $this->planId, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assistantId = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $this->assistantId, 'workspace_id' => $this->workspace->id, 'name' => 'Hotel assistant', 'purpose' => 'Help guests', 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        config(['queue.default' => 'sync']);
        $this->knowledge = app(KnowledgeService::class);
        $this->withoutMiddleware()->actingAs($this->owner);
        View::share('errors', new ViewErrorBag);
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });
    }

    private function url(string $suffix = ''): string
    {
        return '/ai/assistants/'.$this->assistantId.'/knowledge'.$suffix;
    }

    private function add(string $body = 'Check-in starts at 2 pm.', string $audience = 'editor'): object
    {
        $this->post($this->url(), ['title' => 'Hotel policy', 'audience' => $audience, 'content' => $body])->assertRedirect();

        return DB::table('ai_knowledge_sources')->firstOrFail();
    }

    private function publishCurrent(): void
    {
        foreach (DB::table('ai_knowledge_sources')->where('assistant_id', $this->assistantId)->whereNull('revoked_at')->get() as $source) {
            $this->knowledge->review($this->owner, $this->assistantId, $source->latest_version_id);
        }
        $revision = DB::table('ai_assistants')->where('id', $this->assistantId)->value('knowledge_revision');
        $this->post($this->url('/publish'), ['revision' => $revision, 'confirm' => 1])->assertRedirect();
    }

    public function test_review_is_required_before_publication_and_okf_export(): void
    {
        $source = $this->add();
        $this->assertSame('draft', DB::table('ai_knowledge_versions')->value('status'));
        $this->assertCount(0, $this->knowledge->published($this->owner, $this->assistantId));
        $this->postJson($this->url('/publish'), ['revision' => DB::table('ai_assistants')->value('knowledge_revision'), 'confirm' => 1])->assertUnprocessable();
        $this->post($this->url('/sources/'.$source->id.'/review'), ['version' => $source->latest_version_id, 'confirm' => 1])->assertRedirect();
        $this->publishCurrent();
        $this->assertCount(1, $this->knowledge->published($this->owner, $this->assistantId));
        $this->assertCount(0, $this->knowledge->published($this->owner, $this->assistantId, true));
        $this->get($this->url())->assertOk()->assertSee('Check-in starts at 2 pm.');
        $this->get($this->url('/sources/'.$source->id))->assertOk()->assertSee('It is published, so it is in use now.')->assertDontSee('Review this exact version');
        $response = $this->get($this->url('/export'))->assertOk();
        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $zip->open($path);
        $this->assertStringContainsString('okf_version: "0.3"', $zip->getFromName('index.md'));
        $document = $zip->getFromName('concepts/'.$source->id.'.md');
        $this->assertStringContainsString('human:'.$this->owner->id, $document);
        $this->assertStringContainsString('Check-in starts at 2 pm.', $document);
        $zip->close();
        @unlink($path);
        Http::assertNothingSent();
    }

    public function test_updates_keep_old_release_until_review_and_reject_stale_edits(): void
    {
        $source = $this->add('Old policy', 'public');
        $this->publishCurrent();
        $payload = ['title' => 'New policy', 'audience' => 'public', 'content' => 'New policy starts tomorrow.', 'expected_version' => $source->latest_version_id];
        $this->put($this->url('/sources/'.$source->id), $payload)->assertRedirect();
        $this->assertSame('Old policy', $this->knowledge->published($this->owner, $this->assistantId, true)->first()->body);
        $this->putJson($this->url('/sources/'.$source->id), $payload)->assertConflict();
        $latest = DB::table('ai_knowledge_sources')->where('id', $source->id)->value('latest_version_id');
        $this->assertSame('draft', DB::table('ai_knowledge_versions')->where('id', $latest)->value('status'));
        $this->postJson($this->url('/publish'), ['revision' => 0, 'confirm' => 1])->assertConflict();
        $this->publishCurrent();
        $this->assertSame('New policy starts tomorrow.', $this->knowledge->published($this->owner, $this->assistantId, true)->first()->body);
        $this->assertEquals(2, DB::table('ai_knowledge_releases')->count());
    }

    public function test_private_change_and_removal_revoke_old_public_content(): void
    {
        $source = $this->add('Visitor-safe policy', 'public');
        $this->publishCurrent();
        $this->put($this->url('/sources/'.$source->id), ['title' => 'Private details', 'audience' => 'editor', 'content' => 'Internal pricing', 'expected_version' => $source->latest_version_id])->assertRedirect();
        $this->assertCount(0, $this->knowledge->published($this->owner, $this->assistantId, true));
        $this->assertCount(1, $this->knowledge->published($this->owner, $this->assistantId));
        $this->delete($this->url('/sources/'.$source->id), ['confirm' => 1])->assertRedirect();
        $this->assertCount(0, $this->knowledge->published($this->owner, $this->assistantId));
        $this->assertEquals(0, DB::table('ai_knowledge_versions')->sum('stored_bytes'));
        $this->assertEquals(0, DB::table('ai_knowledge_versions')->whereNotNull('body')->count());
        $this->assertSame('', DB::table('ai_knowledge_versions')->value('original'));
    }

    public function test_other_users_and_staff_cannot_access_knowledge(): void
    {
        $source = $this->add('Private business details');
        $other = User::create(['name' => 'Other', 'email' => 'other@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->actingAs($other)->get($this->url())->assertNotFound();
        $this->get($this->url('/sources/'.$source->id))->assertNotFound();
        $this->postJson($this->url(), ['title' => 'Injected', 'audience' => 'public', 'content' => 'Wrong user'])->assertNotFound();
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $other->id, 'role' => 'staff', 'created_at' => now(), 'updated_at' => now()]);
        $this->get($this->url())->assertForbidden();
        $this->deleteJson($this->url('/sources/'.$source->id), ['confirm' => 1])->assertForbidden();
    }

    public function test_quotas_and_failed_ingestion_leave_current_release_untouched(): void
    {
        $source = $this->add();
        $this->publishCurrent();
        DB::table('billing_plan_features')->where('feature_key', 'ai.sources')->update(['limit_quantity' => 1]);
        $this->postJson($this->url(), ['title' => 'Another', 'audience' => 'editor', 'content' => 'Extra'])->assertUnprocessable();
        $this->put($this->url('/sources/'.$source->id), ['title' => 'Bad source', 'audience' => 'editor', 'expected_version' => $source->latest_version_id, 'file' => UploadedFile::fake()->createWithContent('policy.md', "---\ntype: One\ntype: Two\n---\nText")])->assertRedirect();
        $latest = DB::table('ai_knowledge_sources')->value('latest_version_id');
        $this->assertSame('failed', DB::table('ai_knowledge_versions')->where('id', $latest)->value('status'));
        $this->assertCount(1, $this->knowledge->published($this->owner, $this->assistantId));
        DB::table('billing_plan_features')->where('feature_key', 'ai.knowledge_bytes')->update(['limit_quantity' => 1]);
        $this->assertCount(0, $this->knowledge->published($this->owner, $this->assistantId));
    }

    public function test_imported_verification_is_not_local_review_and_extensions_survive(): void
    {
        $body = "---\ntype: Hotel Policy\nx-example-note: preserved\nverified:\n  - by: human:outsider\n    at: '2026-01-01T00:00:00Z'\n---\nNo smoking inside rooms.";
        $this->post($this->url(), ['title' => 'Smoking policy', 'audience' => 'editor', 'file' => UploadedFile::fake()->createWithContent('policy.md', $body)])->assertRedirect();
        $version = DB::table('ai_knowledge_versions')->first();
        $this->assertSame('draft', $version->status);
        $doc = app(OkfDocument::class)->document($version, $version->source_id);
        $this->assertStringContainsString('x-example-note: preserved', $doc);
        $this->assertStringNotContainsString('human:outsider', $doc);
        $this->assertStringNotContainsString('verified:', $doc);
        $this->assertStringContainsString('status: draft', $doc);
    }

    public function test_pdf_extraction_is_local_and_malformed_files_are_rejected(): void
    {
        $stream = 'BT /F1 12 Tf 50 700 Td (Breakfast starts at seven.) Tj ET';
        $objects = ['<< /Type /Catalog /Pages 2 0 R >>', '<< /Type /Pages /Kids [3 0 R] /Count 1 >>', '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>', '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>', '<< /Length '.strlen($stream).' >>'."\nstream\n".$stream."\nendstream"];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $i => $object) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n".$object."\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 6\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf('%010d 00000 n ', $offset)."\n";
        }
        $pdf .= "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
        $this->post($this->url(), ['title' => 'Breakfast', 'audience' => 'editor', 'file' => UploadedFile::fake()->createWithContent('breakfast.pdf', $pdf)])->assertRedirect();
        $version = DB::table('ai_knowledge_versions')->first();
        $this->assertSame('draft', $version->status, $version->error ?? '');
        $this->assertStringContainsString('Breakfast starts at seven.', $version->body);
        $this->postJson($this->url(), ['title' => 'Bad', 'audience' => 'editor', 'file' => UploadedFile::fake()->createWithContent('bad.pdf', 'not a pdf')])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_html_is_escaped_and_publish_replay_is_idempotent(): void
    {
        $source = $this->add('<script>alert("test")</script>');
        $this->publishCurrent();
        $this->publishCurrent();
        $this->assertEquals(1, DB::table('ai_knowledge_releases')->count());
        $this->get($this->url('/sources/'.$source->id))->assertOk()->assertDontSee('<script>alert("test")</script>', false)->assertSee('&lt;script&gt;', false);
    }

    public function test_public_access_cannot_be_restored_without_new_review_and_publication(): void
    {
        $source = $this->add('Old public text', 'public');
        $this->publishCurrent();
        foreach (['editor', 'public'] as $audience) {
            $latest = DB::table('ai_knowledge_sources')->where('id', $source->id)->value('latest_version_id');
            $this->put($this->url('/sources/'.$source->id), ['title' => 'Changed policy', 'audience' => $audience, 'content' => 'Changed text', 'expected_version' => $latest])->assertRedirect();
            $this->assertCount(0, $this->knowledge->published($this->owner, $this->assistantId, true));
        }
        $this->publishCurrent();
        $this->assertSame('Changed text', $this->knowledge->published($this->owner, $this->assistantId, true)->first()->body);
    }

    private function chatReady(): object
    {
        DB::table('billing_plan_features')->insert(['plan_id' => $this->planId, 'feature_key' => 'ai.storefront_chatbot', 'enabled' => true, 'limit_quantity' => 1]);
        $source = $this->add('Check-in starts at 2 pm.', 'public');
        $this->publishCurrent();
        $credential = DB::table('ai_credentials')->insertGetId(['label' => 'Chat provider', 'provider' => 'openai', 'secret' => Crypt::encryptString('test-secret-never-print'), 'enabled' => true, 'consent' => true, 'knowledge_consent' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ai_models')->insert(['credential_id' => $credential, 'label' => 'Chat model', 'model' => 'test-model', 'enabled' => true, 'input_rate' => 100000000, 'cached_rate' => 50000000, 'output_rate' => 400000000, 'created_at' => now(), 'updated_at' => now()]);
        $this->credits->grant($this->workspace->id, AiCredits::units('100'), $this->owner->id, (string) Str::uuid(), 'Test funding');

        return $source;
    }

    private function chatUrl(string $suffix = ''): string
    {
        return '/ai/assistants/'.$this->assistantId.'/playground'.$suffix;
    }

    private function chatPayload(string $question = 'When does check-in start?', string $audience = 'public'): array
    {
        $quote = $this->postJson($this->chatUrl('/quote'), compact('question', 'audience'))->assertOk()->json('quote');

        return compact('question', 'audience', 'quote') + ['request_id' => (string) Str::uuid(), 'consent' => 1];
    }

    private function chatResponse(object $source, string $quote = 'Check-in starts at 2 pm.'): array
    {
        return ['status' => 'completed', 'usage' => ['input_tokens' => 2000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 500], 'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['answered' => true, 'answer' => 'Check-in starts at 2 pm.', 'citations' => [['source_id' => $source->id, 'quote' => $quote]]])]]]]];
    }

    public function test_playground_grounding_citations_billing_and_encrypted_retry(): void
    {
        $source = $this->chatReady();
        Http::fake(['api.openai.com/*' => Http::response($this->chatResponse($source))]);
        $this->withoutVite()->get($this->chatUrl())->assertOk()->assertSee('Website visitor')->assertSee('Estimate credits')->assertSee(route('ai.balance', ['workspace' => $this->workspace->id]), false);
        $payload = $this->chatPayload();
        $first = $this->postJson($this->chatUrl('/answer'), $payload)->assertOk()->assertJsonPath('citations.0.title', 'Hotel policy')->assertJsonPath('credits', '0.4')->json();
        $this->postJson($this->chatUrl('/answer'), $payload)->assertOk()->assertExactJson($first);
        Http::assertSentCount(1);
        Http::assertSent(fn ($r) => str_contains($r['input'], 'Check-in starts at 2 pm.') && $r['store'] === false);
        $this->assertStringNotContainsString('Check-in', DB::table('ai_requests')->value('result'));
        $this->assertSame('99.6', AiCredits::display($this->credits->account($this->workspace->id)->balance));
        $this->assertEquals($this->assistantId, DB::table('ai_requests')->value('assistant_id'));
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
    }

    // ---- Other ways to add knowledge ----------------------------------------------------------

    public function test_a_web_page_is_read_safely_and_can_be_read_again(): void
    {
        \App\Services\Calendar\Webhooks::$resolver = fn (string $host) => ['inside.example' => ['10.0.0.8'], 'meta.example' => ['169.254.169.254']][$host] ?? ['93.184.216.34'];
        try {
            $page = fn (string $time) => '<html><head><title>Rooms and rates</title></head><body><main><h1>Rooms</h1><p>Check-in starts at '.$time.'. Our lake view rooms have a balcony, and breakfast is included for every guest.</p></main></body></html>';
            Http::fake([
                'https://hotel.example/rooms' => Http::sequence()->push($page('2 pm'), 200, ['Content-Type' => 'text/html; charset=utf-8'])->push($page('2 pm'), 200, ['Content-Type' => 'text/html'])->push($page('3 pm'), 200, ['Content-Type' => 'text/html']),
                'https://hotel.example/old' => Http::response('', 301, ['Location' => '/rooms']),
                'https://hotel.example/trick' => Http::response('', 302, ['Location' => 'https://inside.example/admin']),
                'https://hotel.example/empty' => Http::response('<body><div id="app"></div></body>', 200, ['Content-Type' => 'text/html']),
                'https://hotel.example/file' => Http::response('%PDF-', 200, ['Content-Type' => 'application/pdf']),
                '*' => Http::response('secret', 200),
            ]);
            $add = fn (string $url) => $this->post($this->url(), ['audience' => 'public', 'url' => $url]);
            foreach (['https://inside.example/', 'https://meta.example/latest', 'https://127.0.0.1/', 'http://localhost/', 'file:///etc/passwd', 'https://hotel.example/trick', 'https://hotel.example/empty', 'https://hotel.example/file', 'https://user:pass@hotel.example/rooms'] as $bad) {
                $add($bad)->assertSessionHasErrors('url');
            }
            Http::assertNotSent(fn ($r) => str_contains($r->url(), 'inside.example') || str_contains($r->url(), 'meta.example') || str_contains($r->url(), 'localhost'));
            $this->assertSame(0, DB::table('ai_knowledge_sources')->count());

            // Followed to the new address, with the page's own title.
            session()->forget('errors');
            $add('hotel.example/old')->assertRedirect()->assertSessionHasNoErrors();
            $source = DB::table('ai_knowledge_sources')->sole();
            $version = DB::table('ai_knowledge_versions')->sole();
            $this->assertSame(['Rooms and rates', 'https://hotel.example/rooms', 'web', 'draft'], [$source->title, $version->source_url, $version->format, $version->status]);
            $this->assertStringContainsString('Check-in starts at 2 pm.', $version->body);

            $again = $this->url('/sources/'.$source->id.'/refetch');
            $this->withoutVite()->get($this->url('/sources/'.$source->id))->assertOk()->assertSee('Read the page again');
            $this->post($again)->assertSessionHas('status', 'The page has not changed since you last added it.');
            $this->post($again)->assertSessionHas('status', 'The page has changed. Check the new text, approve it, then publish.');
            $this->assertSame(['draft', 2], [DB::table('ai_knowledge_versions')->orderByDesc('number')->value('status'), (int) DB::table('ai_knowledge_versions')->max('number')]);
        } finally {
            \App\Services\Calendar\Webhooks::$resolver = null;
        }
    }

    public function test_questions_and_answers_are_added_as_pairs_and_only_one_way_at_a_time(): void
    {
        $post = fn (array $data) => $this->post($this->url(), $data + ['title' => 'FAQ', 'audience' => 'public']);
        $post(['faq' => [['q' => 'Parking?', 'a' => '']]])->assertSessionHasErrors('faq.0.a');
        $post(['faq' => [['q' => 'Parking?', 'a' => 'Free.']], 'content' => 'Something else'])->assertSessionHasErrors('file');
        $post([])->assertSessionHasErrors('file');
        $this->post($this->url(), ['audience' => 'public', 'content' => 'No title'])->assertSessionHasErrors('title');
        session()->forget('errors');
        $post(['faq' => [['q' => 'Parking?', 'a' => 'Free for guests.'], ['q' => '', 'a' => ''], ['q' => 'Pets?', 'a' => 'Small dogs.']]])->assertSessionHasNoErrors();
        $this->assertSame("Question: Parking?\nAnswer: Free for guests.\n\nQuestion: Pets?\nAnswer: Small dogs.", DB::table('ai_knowledge_versions')->value('body'));
    }

    public function test_a_large_knowledge_base_sends_the_passages_that_fit_the_question(): void
    {
        $source = $this->chatReady();
        $filler = str_repeat("The garden has roses and old trees that people like to look at.\n", 200);
        $this->post($this->url(), ['title' => 'Guide', 'audience' => 'public', 'content' => $filler."The airport shuttle leaves every hour from gate four.\n".$filler])->assertRedirect();
        $this->publishCurrent();
        Http::fake(['api.openai.com/*' => Http::response($this->unknownReply())]);
        $this->postJson($this->chatUrl('/answer'), $this->chatPayload('Is there an airport shuttle?'))->assertOk();
        $this->postJson($this->chatUrl('/answer'), $this->chatPayload('hello'))->assertOk();
        [$first, $second] = [Http::recorded()[0][0]['input'], Http::recorded()[1][0]['input']];
        $this->assertStringContainsString('airport shuttle leaves every hour', $first);
        $this->assertLessThan(5000, strlen($first));
        // Nothing matches a greeting, yet the AI still gets something to work with.
        $this->assertCount(2, json_decode($second, true)['sources']);
    }

    private function unknownReply(): array
    {
        return ['status' => 'completed', 'usage' => ['input_tokens' => 1000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 20], 'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['answered' => false, 'kind' => 'unknown', 'answer' => '', 'citations' => []])]]]]];
    }

    public function test_an_assistant_without_published_knowledge_abstains_without_cost(): void
    {
        $source = $this->chatReady();
        $this->knowledge->delete($this->owner, $this->assistantId, $source->id);
        Http::fake();
        $this->postJson($this->chatUrl('/answer'), $this->chatPayload())->assertOk()->assertJsonPath('answered', false)->assertJsonPath('credits', '0');
        Http::assertNothingSent();
        $this->withoutVite()->get('/ai/usage')->assertOk()->assertSee('chat.playground');
    }

    public function test_playground_never_sends_private_or_draft_content(): void
    {
        $source = $this->chatReady();
        Http::fake(['api.openai.com/*' => Http::response($this->unknownReply())]);
        $this->post($this->url(), ['title' => 'Private', 'audience' => 'editor', 'content' => 'Secret access code is violet.'])->assertRedirect();
        $this->publishCurrent();
        $payload = $this->chatPayload('What is the secret access code?');
        $this->postJson($this->chatUrl('/answer'), $payload)->assertOk()->assertJsonPath('answered', false);
        Http::assertSent(fn ($r) => str_contains($r['input'], 'Check-in starts') && ! str_contains($r['input'], 'violet'));
        $editor = $this->postJson($this->chatUrl('/quote'), ['question' => 'What is the secret access code?', 'audience' => 'editor'])->assertOk();
        $this->assertEquals(2, $editor->json('source_count'));
        $this->post($this->url(), ['title' => 'Unpublished', 'audience' => 'public', 'content' => 'Helicopter landing costs 500.'])->assertRedirect();
        $this->postJson($this->chatUrl('/quote'), ['question' => 'Helicopter landing?', 'audience' => 'public'])->assertOk()->assertJsonPath('source_count', 1);
    }

    public function test_playground_rejects_fabricated_citations_and_releases_reservation(): void
    {
        $source = $this->chatReady();
        Http::fake(['api.openai.com/*' => Http::response($this->chatResponse($source, 'A fabricated quotation.'))]);
        $this->postJson($this->chatUrl('/answer'), $this->chatPayload())->assertUnprocessable();
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
        $this->assertSame('100', AiCredits::display($this->credits->account($this->workspace->id)->balance));
        $this->assertEquals('invalid_citations', DB::table('ai_attempts')->value('status'));
    }

    public function test_playground_rechecks_revocation_during_generation(): void
    {
        $source = $this->chatReady();
        Http::fake(function () use ($source) {
            $this->knowledge->delete($this->owner, $this->assistantId, $source->id);

            return Http::response($this->chatResponse($source));
        });
        $this->postJson($this->chatUrl('/answer'), $this->chatPayload())->assertConflict();
        $this->assertNull(DB::table('ai_requests')->value('result'));
        $this->assertSame('100', AiCredits::display($this->credits->account($this->workspace->id)->balance));
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
    }

    public function test_playground_consent_plan_access_and_price_changes_are_enforced(): void
    {
        $this->chatReady();
        $payload = $this->chatPayload();
        $this->postJson($this->chatUrl('/answer'), array_replace($payload, ['consent' => 0]))->assertUnprocessable();
        DB::table('ai_models')->increment('output_rate');
        $this->postJson($this->chatUrl('/answer'), $payload)->assertConflict();
        DB::table('ai_credentials')->update(['knowledge_consent' => false]);
        $this->postJson($this->chatUrl('/quote'), ['question' => 'Check-in time?', 'audience' => 'public'])->assertUnprocessable();
        DB::table('billing_plan_features')->where('feature_key', 'ai.storefront_chatbot')->update(['enabled' => false]);
        $this->postJson($this->chatUrl('/quote'), ['question' => 'Check-in time?', 'audience' => 'public'])->assertUnprocessable();
        $other = User::create(['name' => 'Other', 'email' => 'other-chat@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->actingAs($other)->postJson($this->chatUrl('/quote'), ['question' => 'Check-in time?', 'audience' => 'editor'])->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_playground_fallback_and_expiry_keep_billing_totals(): void
    {
        $source = $this->chatReady();
        $credential = DB::table('ai_credentials')->insertGetId(['label' => 'Fallback', 'provider' => 'anthropic', 'secret' => Crypt::encryptString('test-secret'), 'enabled' => true, 'consent' => true, 'knowledge_consent' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ai_models')->insert(['credential_id' => $credential, 'label' => 'Fallback', 'model' => 'fallback-model', 'priority' => 200, 'enabled' => true, 'input_rate' => 100000000, 'cached_rate' => 50000000, 'output_rate' => 400000000, 'created_at' => now(), 'updated_at' => now()]);
        $plan = json_decode($this->chatResponse($source)['output'][0]['content'][0]['text'], true);
        Http::fake(['api.openai.com/*' => Http::response([], 503), 'api.anthropic.com/*' => Http::response(['stop_reason' => 'tool_use', 'usage' => ['input_tokens' => 2000, 'output_tokens' => 500], 'content' => [['type' => 'tool_use', 'name' => 'knowledge_answer', 'input' => $plan]]])]);
        $payload = $this->chatPayload();
        $this->postJson($this->chatUrl('/answer'), $payload)->assertOk()->assertJsonPath('model', 'fallback-model');
        $this->postJson($this->chatUrl('/answer'), $payload)->assertOk();
        Http::assertSentCount(2);
        DB::table('ai_requests')->update(['created_at' => now()->subDays(2)]);
        $this->artisan('ai:expire-playground')->assertSuccessful();
        $this->assertNull(DB::table('ai_requests')->value('result'));
        $this->assertEquals(1, DB::table('ai_ledger')->where('kind', 'usage')->count());
        $this->postJson($this->chatUrl('/answer'), $payload)->assertGone();
    }

    public function test_playground_insufficient_credits_and_failed_provider_never_charge(): void
    {
        $this->chatReady();
        $payload = $this->chatPayload();
        DB::table('ai_accounts')->update(['balance' => 0]);
        $this->postJson($this->chatUrl('/answer'), $payload)->assertUnprocessable();
        Http::assertNothingSent();
        DB::table('ai_accounts')->update(['balance' => AiCredits::units('100')]);
        Http::fake(['api.openai.com/*' => Http::response([], 503)]);
        $this->postJson($this->chatUrl('/answer'), $payload)->assertUnprocessable();
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
        $this->assertSame('100', AiCredits::display($this->credits->account($this->workspace->id)->balance));
    }

    public function test_playground_replay_cannot_restore_revoked_knowledge(): void
    {
        $source = $this->chatReady();
        Http::fake(['api.openai.com/*' => Http::response($this->chatResponse($source))]);
        $payload = $this->chatPayload();
        $this->postJson($this->chatUrl('/answer'), $payload)->assertOk();
        $this->knowledge->delete($this->owner, $this->assistantId, $source->id);
        $this->postJson($this->chatUrl('/answer'), $payload)->assertConflict();
        Http::assertSentCount(1);
        $this->assertEquals(1, DB::table('ai_ledger')->where('kind', 'usage')->count());
    }

    private function deploymentData(): array
    {
        return ['name' => 'Hotel website', 'origin' => 'http://localhost:9000', 'greeting' => 'Ask about our hotel.', 'theme' => 'teal', 'position' => 'right', 'daily_limit' => '10', 'monthly_limit' => '100', 'consent' => 1];
    }

    private function widgetReady(): array
    {
        $source = $this->chatReady();
        DB::table('billing_plan_features')->insert(['plan_id' => $this->planId, 'feature_key' => 'ai.deployments', 'enabled' => true, 'limit_quantity' => 2]);
        $service = app(WidgetDeployments::class);
        $id = $service->save($this->owner, $this->assistantId, $this->deploymentData());
        $service->verify($this->owner, $this->assistantId, $id);
        $service->save($this->owner, $this->assistantId, $this->deploymentData() + ['enabled' => true], $id);
        $token = $service->start($id, 'http://localhost:9000')['token'];

        return [$id, $token, $source];
    }

    public function test_widget_public_answers_charge_workspace_once_without_owner_discount(): void
    {
        [$id, $token, $source] = $this->widgetReady();
        DB::table('ai_price_overrides')->insert(['user_id' => $this->owner->id, 'model_id' => DB::table('ai_models')->value('id'), 'input_rate' => 0, 'cached_rate' => 0, 'output_rate' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['api.openai.com/*' => Http::response($this->chatResponse($source))]);
        $payload = ['question' => 'When does check-in start?', 'request_id' => (string) Str::uuid(), 'audience' => 'editor'];
        $this->withToken($token)->postJson('/widget/'.$id.'/message', $payload)->assertOk()->assertJsonPath('answer', 'Check-in starts at 2 pm.')->assertJsonMissingPath('credits')->assertJsonMissingPath('model')->assertJsonMissingPath('citations.0.source_id');
        $this->postJson('/widget/'.$id.'/message', $payload)->assertOk();
        Http::assertSentCount(1);
        $this->assertSame('99.6', AiCredits::display($this->credits->account($this->workspace->id)->balance));
        $this->assertSame('chat.visitor', DB::table('ai_requests')->value('action'));
        $this->assertSame($id, DB::table('ai_requests')->value('deployment_id'));
        $this->assertStringNotContainsString('Check-in', DB::table('ai_requests')->value('result'));
        $this->withoutVite()->get('/ai/usage')->assertOk()->assertSee('Website visitor');
    }

    public function test_widget_cannot_read_private_or_draft_sources_or_reuse_another_session(): void
    {
        [$id, $token] = $this->widgetReady();
        $this->post($this->url(), ['title' => 'Secret', 'audience' => 'editor', 'content' => 'Secret access code is violet.'])->assertRedirect();
        $this->publishCurrent();
        $this->post($this->url(), ['title' => 'Draft', 'audience' => 'public', 'content' => 'Helicopter landing costs 500.'])->assertRedirect();
        Http::fake(['api.openai.com/*' => Http::response($this->unknownReply())]);
        $payload = ['question' => 'What is the secret access code?', 'request_id' => (string) Str::uuid(), 'audience' => 'editor'];
        $this->withToken($token)->postJson('/widget/'.$id.'/message', $payload)->assertOk()->assertJsonPath('answered', false);
        $other = app(WidgetDeployments::class)->start($id, 'http://localhost:9000')['token'];
        $this->withToken($other)->postJson('/widget/'.$id.'/message', $payload)->assertConflict();
        $this->postJson('/widget/'.$id.'/message', ['question' => 'Helicopter landing?', 'request_id' => (string) Str::uuid()])->assertOk()->assertJsonPath('answered', false);
        Http::assertSentCount(2);
        foreach (Http::recorded() as [$sent]) {
            $this->assertStringNotContainsString('violet', $sent['input']);
            $this->assertStringNotContainsString('costs 500', $sent['input']);
        }
    }

    public function test_widget_origin_session_expiry_and_immediate_pause(): void
    {
        [$id, $token] = $this->widgetReady();
        $this->get('/widget/'.$id.'?origin='.urlencode('https://evil.example'))->assertForbidden();
        $this->get('/widget/'.$id.'?origin='.urlencode('http://localhost:9000'))->assertOk()->assertHeader('Content-Security-Policy', "default-src 'none'; script-src 'self'; style-src 'self'; connect-src 'self'; img-src 'none'; base-uri 'none'; form-action 'none'; object-src 'none'; frame-ancestors http://localhost:9000");
        $payload = ['question' => 'Check-in time?', 'request_id' => (string) Str::uuid()];
        $this->withToken('tampered')->postJson('/widget/'.$id.'/message', $payload)->assertUnauthorized();
        DB::table('ai_widget_sessions')->update(['expires_at' => now()->subMinute()]);
        $this->withToken($token)->postJson('/widget/'.$id.'/message', $payload)->assertUnauthorized();
        $token = app(WidgetDeployments::class)->start($id, 'http://localhost:9000')['token'];
        DB::table('ai_deployments')->where('id', $id)->update(['enabled' => false]);
        $this->withToken($token)->postJson('/widget/'.$id.'/message', $payload)->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_widget_budget_reserves_inflight_spend_and_caps_session_questions(): void
    {
        [$id, $token, $source] = $this->widgetReady();
        $service = app(WidgetDeployments::class);
        $visitor = $service->visitor($id, $token);
        $account = $this->credits->account($this->workspace->id);
        // Both reservations fit separately, but not together under a ten-credit deployment cap.
        config(['ai_widget.request_credits' => 10]);
        $first = $visitor->reserve($account, $this->owner->id, (string) Str::uuid(), 'budget-one', AiCredits::units(6));
        $otherToken = $service->start($id, 'http://localhost:9000')['token'];
        $other = $service->visitor($id, $otherToken);
        try {
            $other->reserve($account, $this->owner->id, (string) Str::uuid(), 'budget-two', AiCredits::units(6));
            $this->fail('Concurrent budget was exceeded');
        } catch (HttpException $e) {
            $this->assertSame(429, $e->getStatusCode());
        }
        $this->credits->finish($first->id);
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
        config(['ai_widget.session_questions' => 1]);
        $this->withToken($token)->postJson('/widget/'.$id.'/message', ['question' => 'Check-in time?', 'request_id' => (string) Str::uuid()])->assertStatus(429);
        Http::assertNothingSent();
    }

    public function test_widget_plan_downgrade_and_pause_during_generation_release_credits(): void
    {
        [$id, $token, $source] = $this->widgetReady();
        Http::fake(function () use ($id, $source) {
            DB::table('ai_deployments')->where('id', $id)->update(['enabled' => false]);

            return Http::response($this->chatResponse($source));
        });
        $this->withToken($token)->postJson('/widget/'.$id.'/message', ['question' => 'Check-in time?', 'request_id' => (string) Str::uuid()])->assertNotFound();
        $this->assertSame('100', AiCredits::display($this->credits->account($this->workspace->id)->balance));
        $this->assertEquals(0, $this->credits->account($this->workspace->id)->reserved);
        DB::table('ai_deployments')->where('id', $id)->update(['enabled' => true]);
        DB::table('billing_plan_features')->where('feature_key', 'ai.deployments')->update(['enabled' => false]);
        $this->postJson('/widget/'.$id.'/session', ['origin' => 'http://localhost:9000', 'consent' => 1])->assertForbidden();
        $this->put('/ai/assistants/'.$this->assistantId.'/deployments/'.$id, $this->deploymentData())->assertRedirect();
        $this->assertFalse((bool) DB::table('ai_deployments')->where('id', $id)->value('enabled'));
    }

    public function test_deployment_management_requires_verification_and_scope_and_enforces_slots(): void
    {
        [$id] = $this->widgetReady();
        $base = '/ai/assistants/'.$this->assistantId.'/deployments';
        $this->withoutVite()->get($base)->assertOk()->assertSee('data-chatbot=')->assertSee('studio-chat=');
        $this->postJson($base, array_replace($this->deploymentData(), ['origin' => 'http://remote.example']))->assertUnprocessable();
        $this->postJson($base, array_replace($this->deploymentData(), ['origin' => 'https://hotel.example', 'enabled' => true]))->assertUnprocessable();
        $this->post($base, array_replace($this->deploymentData(), ['origin' => 'https://hotel.example']))->assertRedirect();
        $this->postJson($base, $this->deploymentData())->assertUnprocessable();
        $this->put($base.'/'.$id, array_replace($this->deploymentData(), ['origin' => 'https://changed.example']))->assertRedirect();
        $this->assertNull(DB::table('ai_deployments')->where('id', $id)->value('verified_at'));
        $other = User::create(['name' => 'Other', 'email' => 'deployment-other@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->actingAs($other)->get($base)->assertNotFound();
    }

    public function test_widget_anonymous_transport_needs_origin_but_no_cookies_and_redacts_errors(): void
    {
        [$id] = $this->widgetReady();
        $this->app['auth']->forgetGuards();
        config(['cache.default' => 'array', 'session.driver' => 'array']);
        $this->withMiddleware();
        $response = $this->withHeader('Origin', url('/'))->postJson('/widget/'.$id.'/session', ['origin' => 'http://localhost:9000', 'consent' => 1])->assertOk()->assertJsonStructure(['token']);
        $this->assertCount(0, $response->headers->getCookies());
        $this->withHeader('Origin', 'https://evil.example')->postJson('/widget/'.$id.'/session', ['origin' => 'http://localhost:9000', 'consent' => 1])->assertForbidden()->assertExactJson(['message' => 'This chatbot is unavailable. Please contact the website directly.']);
        $this->withHeader('Origin', url('/'))->withToken($response->json('token'))->postJson('/widget/'.$id.'/message', ['question' => 'Check-in time?', 'request_id' => (string) Str::uuid()])->assertStatus(500)->assertJsonMissingPath('exception')->assertExactJson(['message' => 'This chatbot is unavailable. Please contact the website directly.']);
    }

    public function test_deployment_dns_verification_matches_exact_challenge(): void
    {
        [$id] = $this->widgetReady();
        $service = app(\App\Services\Ai\WidgetDeployments::class);
        $service->save($this->owner, $this->assistantId, array_replace($this->deploymentData(), ['origin' => 'https://hotel.example']), $id);
        $d = DB::table('ai_deployments')->where('id', $id)->first();
        $mock = \Mockery::mock(\App\Services\Ai\WidgetDeployments::class, [$this->knowledge, app(\App\Services\Ai\AiPlans::class), app(\App\Services\ToolSwitches::class)])->makePartial();
        $mock->shouldReceive('records')->with('hotel.example')->once()->andReturn([['txt' => 'wrong-challenge']]);
        $this->app->instance(\App\Services\Ai\WidgetDeployments::class, $mock);
        $url = '/ai/assistants/'.$this->assistantId.'/deployments/'.$id.'/verify';
        $this->postJson($url)->assertUnprocessable();
        $mock->shouldReceive('records')->with('hotel.example')->once()->andReturn([['txt' => 'studio-chat='.$id.'.'.$d->verification_token]]);
        $this->post($url)->assertRedirect();
        $this->assertNotNull(DB::table('ai_deployments')->where('id', $id)->value('verified_at'));
    }

    public function test_widget_monthly_and_workspace_caps_and_cleanup_preserve_financial_history(): void
    {
        [$id, $token, $source] = $this->widgetReady();
        Http::fake(['api.openai.com/*' => Http::response($this->chatResponse($source))]);
        $this->withToken($token)->postJson('/widget/'.$id.'/message', ['question' => 'Check-in time?', 'request_id' => (string) Str::uuid()])->assertOk();
        config(['ai_widget.workspace_monthly_credits' => 1]);
        $this->postJson('/widget/'.$id.'/message', ['question' => 'Check-in time?', 'request_id' => (string) Str::uuid()])->assertStatus(429);
        Http::assertSentCount(1);
        DB::table('ai_requests')->update(['created_at' => now()->subDays(2)]);
        DB::table('ai_widget_sessions')->update(['expires_at' => now()->subMinute()]);
        $this->artisan('ai:expire-playground')->assertSuccessful();
        $this->artisan('ai:expire-widget-sessions')->assertSuccessful();
        $this->assertNull(DB::table('ai_requests')->value('result'));
        $this->assertSame(0, DB::table('ai_widget_sessions')->count());
        $this->assertSame(1, DB::table('ai_ledger')->where('kind', 'usage')->count());
    }
}
