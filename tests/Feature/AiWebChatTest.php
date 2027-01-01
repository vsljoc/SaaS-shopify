<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\AnswerWebChat;
use App\Mail\WebChatAlertMail;
use App\Models\User;
use App\Services\Ai\AiCredits;
use App\Services\Ai\ChatPlayground;
use App\Services\Ai\KnowledgeService;
use App\Services\Ai\WebChats;
use App\Services\Ai\WidgetDeployments;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\MakesSites;
use Tests\TestCase;

class AiWebChatTest extends TestCase
{
    use MakesSites;

    private const ORIGIN = 'http://localhost:9000';

    private User $owner;

    private object $workspace;

    private AiCredits $credits;

    private string $planId;

    private string $assistantId;

    private string $deploymentId;

    private object $source;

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
        foreach (['2026_12_22_000001_create_ai_platform_tables', '2026_12_20_000002_create_wallet_tables', '2026_11_30_000005_create_billing_foundation', '2027_01_13_000001_create_billing_addons', '2026_12_23_000001_create_ai_assistants_and_grants', '2026_12_23_000003_add_ai_playground', '2026_12_23_000004_create_ai_deployments', '2026_12_23_000002_create_ai_knowledge', '2026_12_28_000001_create_ai_web_chats', '2027_01_01_000001_add_chat_teams_hours_alerts', '2027_01_02_000001_add_chat_booking_and_presence', '2027_01_03_000001_add_chat_cost_control', '2026_12_24_000001_create_calendar_tables', '2027_01_04_000001_add_booking_page_hours_and_sites', '2027_01_04_000002_add_chat_site_and_schedule', '2027_01_05_000001_add_chatbot_settings', '2027_01_22_000001_add_ai_meaning_and_bills'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
        $this->createSitesTable();
        $this->owner = User::create(['name' => 'Asha Owner', 'email' => 'owner@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->owner->forceFill(['email_verified_at' => now()])->save();
        $this->credits = app(AiCredits::class);
        $this->workspace = $this->credits->workspace($this->owner);
        Http::preventStrayRequests();
        $this->planId = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $this->planId, 'code' => 'chat-test', 'name' => 'Chat', 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        foreach (['ai.assistants' => 3, 'ai.sources' => 10, 'ai.knowledge_bytes' => 25000000, 'ai.storefront_chatbot' => 1, 'ai.deployments' => 2] as $key => $limit) {
            DB::table('billing_plan_features')->insert(['plan_id' => $this->planId, 'feature_key' => $key, 'enabled' => true, 'limit_quantity' => $limit]);
        }
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $this->workspace->id, 'plan_id' => $this->planId, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addMonth(), 'created_at' => now(), 'updated_at' => now()]);
        $this->assistantId = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $this->assistantId, 'workspace_id' => $this->workspace->id, 'name' => 'Hotel assistant', 'purpose' => 'Help guests', 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        config(['queue.default' => 'sync']);
        $this->withoutMiddleware()->actingAs($this->owner);
        View::share('errors', new ViewErrorBag);
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });

        // Published public knowledge, a model, credits and a live deployment for the website.
        $this->post('/ai/assistants/'.$this->assistantId.'/knowledge', ['title' => 'Hotel policy', 'audience' => 'public', 'content' => 'Check-in starts at 2 pm. Breakfast is served from 7 am.'])->assertRedirect();
        $this->source = DB::table('ai_knowledge_sources')->firstOrFail();
        $knowledge = app(KnowledgeService::class);
        $knowledge->review($this->owner, $this->assistantId, $this->source->latest_version_id);
        $this->post('/ai/assistants/'.$this->assistantId.'/knowledge/publish', ['revision' => DB::table('ai_assistants')->value('knowledge_revision'), 'confirm' => 1])->assertRedirect();
        $credential = DB::table('ai_credentials')->insertGetId(['label' => 'Chat provider', 'provider' => 'openai', 'secret' => Crypt::encryptString('test-secret-never-print'), 'enabled' => true, 'consent' => true, 'knowledge_consent' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('ai_models')->insert(['credential_id' => $credential, 'label' => 'Chat model', 'model' => 'test-model', 'enabled' => true, 'input_rate' => 100000000, 'cached_rate' => 50000000, 'output_rate' => 400000000, 'created_at' => now(), 'updated_at' => now()]);
        $this->credits->grant($this->workspace->id, AiCredits::units('100'), $this->owner->id, (string) Str::uuid(), 'Test funding');
        $service = app(WidgetDeployments::class);
        $this->deploymentId = $service->save($this->owner, $this->assistantId, $this->deploymentData());
        $service->verify($this->owner, $this->assistantId, $this->deploymentId);
        $service->save($this->owner, $this->assistantId, $this->deploymentData() + ['enabled' => true], $this->deploymentId);
    }

    public function test_what_stops_a_chatbot_is_said_before_the_form_is_sent(): void
    {
        $this->withMiddleware()->actingAs($this->owner);
        $url = '/ai/assistants/'.$this->assistantId.'/deployments';
        $ask = fn (array $over, string $fields) => $this->postJson($url, $over + $this->deploymentData(), ['Precognition' => 'true', 'Precognition-Validate-Only' => $fields]);
        $before = DB::table('ai_deployments')->get();

        $ask(['name' => 'Second', 'origin' => 'http://not-safe.example'], 'name,origin')->assertUnprocessable()->assertJsonValidationErrors('origin');
        $ask(['name' => 'Second', 'origin' => 'https://second.example'], 'name,origin')->assertNoContent();
        $this->assertEquals($before, DB::table('ai_deployments')->get());
    }

    private function deploymentData(array $extra = []): array
    {
        return $extra + ['name' => 'Hotel website', 'origin' => self::ORIGIN, 'greeting' => 'Ask about our hotel.', 'theme' => 'teal', 'position' => 'right', 'daily_limit' => '10', 'monthly_limit' => '100', 'consent' => 1];
    }

    private function aiReply(string $answer = 'Check-in starts at 2 pm.', string $quote = 'Check-in starts at 2 pm.'): array
    {
        return ['status' => 'completed', 'usage' => ['input_tokens' => 2000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 500], 'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['answered' => true, 'answer' => $answer, 'citations' => [['source_id' => $this->source->id, 'quote' => $quote]]])]]]]];
    }

    /** A reply that is not an answer from the sources: a greeting, a question back, or a wish the AI recognised. */
    private function aiKind(string $kind, string $text = ''): array
    {
        $reply = $this->aiReply();
        $reply['output'][0]['content'][0]['text'] = json_encode(['answered' => $text !== '', 'kind' => $kind, 'answer' => $text, 'citations' => []]);

        return $reply;
    }

    private function url(string $action): string
    {
        return '/widget/'.$this->deploymentId.'/chat/'.$action;
    }

    private function startChat(): string
    {
        return $this->postJson($this->url('start'), ['origin' => self::ORIGIN, 'consent' => 1, 'page' => self::ORIGIN.'/rooms?coupon=secret'])->assertOk()->json('token');
    }

    private function say(string $token, string $text, ?string $id = null)
    {
        return $this->withToken($token)->postJson($this->url('send'), ['text' => $text, 'client_id' => $id ?? (string) Str::uuid()]);
    }

    private function poll(string $token, int $after = 0): array
    {
        return $this->withToken($token)->postJson($this->url('poll'), ['after' => $after])->assertOk()->json();
    }

    private function chat(): object
    {
        return DB::table('ai_chats')->firstOrFail();
    }

    public function test_a_chat_is_saved_answered_by_the_ai_and_read_back_with_its_secret(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();

        $state = $this->poll($token);
        $this->assertSame(['visitor', 'ai'], array_column($state['messages'], 'role'));
        $this->assertSame('Check-in starts at 2 pm.', $state['messages'][1]['text']);
        $this->assertSame([['title' => 'Hotel policy', 'quote' => 'Check-in starts at 2 pm.']], $state['messages'][1]['sources']);
        $this->assertFalse($state['typing']);
        $this->assertSame('ai', $state['mode']);
        $this->assertSame([], $this->poll($token, $state['messages'][1]['id'])['messages']);

        // Only a hash of the secret is stored, and only the page path, never its query string.
        $chat = $this->chat();
        $this->assertSame(hash('sha256', $token), $chat->token_hash);
        $this->assertSame(self::ORIGIN.'/rooms', $chat->page_url);
        $this->assertSame('99.6', AiCredits::display($this->credits->account($this->workspace->id)->balance));
        $this->assertSame('chat.visitor', DB::table('ai_requests')->value('action'));

        // A retried send with the same id is saved once and answered once.
        $id = (string) Str::uuid();
        $this->say($token, 'Thanks!', $id)->assertOk();
        $this->say($token, 'Thanks!', $id)->assertOk();
        $this->assertSame(1, DB::table('ai_chat_messages')->where('body', 'Thanks!')->count());
    }

    public function test_an_answer_is_written_while_the_visitor_watches(): void
    {
        $whole = $this->aiReply();
        $text = json_encode(['answered' => true, 'kind' => 'answer', 'citations' => [['source_id' => $this->source->id, 'quote' => 'Check-in starts at 2 pm.']], 'answer' => 'Check-in starts at 2 pm.']);
        $whole['output'][0]['content'][0]['text'] = $text;
        $stream = '';
        foreach (str_split($text, 12) as $piece) {
            $stream .= 'data: '.json_encode(['type' => 'response.output_text.delta', 'delta' => $piece])."\n\n";
        }
        Http::fake(['api.openai.com/*' => Http::response($stream.'data: '.json_encode(['type' => 'response.completed', 'response' => $whole])."\n\n", 200, ['Content-Type' => 'text/event-stream'])]);
        Queue::fake([AnswerWebChat::class]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();
        $drafts = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Cache\Events\KeyWritten::class, function ($e) use (&$drafts, $token): void {
            if (str_starts_with($e->key, 'chat.draft.')) {
                $drafts[] = $this->poll($token)['draft'];
            }
        });
        Queue::pushed(AnswerWebChat::class)->first()->handle(app(WebChats::class), app(ChatPlayground::class));

        $this->assertTrue(Http::recorded()[0][0]['stream']);
        $this->assertNotSame([], $drafts);
        $this->assertStringStartsWith($drafts[0], 'Check-in starts at 2 pm.');
        $state = $this->poll($token);
        $this->assertNull($state['draft']);
        $this->assertSame('Check-in starts at 2 pm.', $state['messages'][1]['text']);
        $this->assertSame('99.6', AiCredits::display($this->credits->account($this->workspace->id)->balance));
    }

    public function test_search_by_meaning_finds_text_without_a_shared_word_and_words_still_work_when_it_fails(): void
    {
        // The question and the text about dogs point the same way; everything else points elsewhere.
        $vector = fn (string $t): array => array_replace(array_fill(0, 512, 0.0), [preg_match('/hund|dogs/i', $t) ? 0 : 1 => 2.0]);
        Http::fake(['api.openai.com/v1/embeddings' => fn ($r) => Http::response(['data' => array_map(fn ($t, $i) => ['index' => $i, 'embedding' => $vector($t)], $r['input'], array_keys($r['input'])), 'usage' => ['total_tokens' => 7]])]);
        $meaning = app(\App\Services\Ai\KnowledgeMeaning::class);
        $this->assertSame(0, $meaning->index());
        $published = app(KnowledgeService::class)->publishedQuery($this->owner, $this->assistantId, true);
        $this->assertSame([], $meaning->near($published, 'Darf mein Hund mit?'));
        Http::assertNothingSent();

        app(\App\Repositories\PlatformSettingsRepository::class)->write('ai_meaning', ['on' => true, 'model' => 'text-embedding-3-small', 'credential_id' => DB::table('ai_credentials')->value('id')], $this->owner->id);
        DB::table('ai_knowledge_versions')->update(['body' => str_repeat("The garden has old trees and a pond.\n", 60).str_repeat("Small dogs are welcome.\n", 2)]);
        $this->assertSame(1, $meaning->index());
        $this->assertSame(0, $meaning->index());
        $found = $meaning->near($published, 'Darf mein Hund mit?');
        $this->assertCount(1, $found);
        $this->assertStringContainsString('Small dogs are welcome.', $found[0]['text']);
        $sent = Http::recorded()->count();
        $meaning->near($published, 'Darf mein Hund mit?');
        $this->assertSame($sent, Http::recorded()->count(), 'The same question is not paid for twice.');
        $this->assertSame(7 * $sent, (int) DB::table('ai_embedding_use')->sum('tokens'));

        // Text that is taken down is not found any more, and the provider being away stops nothing.
        DB::table('ai_knowledge_sources')->update(['revoked_at' => now()]);
        $this->assertSame([], $meaning->near($published, 'Darf mein Hund mit?'));
        DB::table('ai_knowledge_sources')->update(['revoked_at' => null]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response([], 500)]);
        $this->assertSame([], $meaning->near($published, 'Something new'));
        $this->assertNotSame([], \App\Services\Ai\KnowledgeMatch::pick($published, 'garden pond', '', $meaning));
    }

    public function test_our_count_is_compared_with_the_bill_and_the_books_agree(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->say($this->startChat(), 'When does check-in start?')->assertOk();
        $books = app(\App\Services\Ai\AiBooks::class);
        $month = now('UTC')->format('Y-m');
        [$line] = $books->month($month);
        $this->assertSame(['openai', 'test-model', 1, 2000, 500], [$line['provider'], $line['model'], $line['asked'], $line['input'], $line['output']]);
        $this->assertSame(400000, $books->charged($month));
        $this->assertTrue($books->wrong()->isEmpty());
        $this->assertSame(0, $books->wrongAnswers());

        $admin = User::create(['name' => 'Admin', 'email' => 'admin@example.test', 'password' => 'password', 'role' => 'super_admin']);
        $admin->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($admin);
        $this->get('/platform/ai/books')->assertOk()->assertSee('test-model')->assertSee('Not compared yet')->assertSee('Agree');
        $bill = ['month' => $month, 'provider' => 'openai', 'model' => 'test-model', 'input_tokens' => 2010, 'output_tokens' => 500];
        $this->post('/platform/ai/books', $bill)->assertSessionHasNoErrors();
        $this->get('/platform/ai/books')->assertSee('Agrees');
        $this->post('/platform/ai/books', ['input_tokens' => 4000] + $bill)->assertSessionHasNoErrors();
        $this->assertSame(1, DB::table('ai_bills')->count());
        $this->get('/platform/ai/books')->assertSee('50% apart');
        DB::table('ai_accounts')->increment('balance', 5);
        $this->assertSame(1, $books->wrong()->count());
        $this->put('/platform/ai/meaning', ['on' => 1, 'model' => 'text-embedding-3-small', 'credential_id' => 999])->assertSessionHasErrors('credential_id');
        session()->forget('errors');
        $this->put('/platform/ai/meaning', ['on' => 1, 'model' => 'text-embedding-3-small', 'credential_id' => DB::table('ai_credentials')->value('id')])->assertSessionHasNoErrors();
        $this->get('/platform/ai/books')->assertSee('0 of 1 published texts are ready');
    }

    public function test_a_follow_up_question_is_sent_with_the_earlier_messages(): void
    {
        Http::fakeSequence('api.openai.com/*')->push($this->aiReply())->push($this->aiReply('Breakfast is served from 7 am.', 'Breakfast is served from 7 am.'));
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?');
        $this->say($token, 'And breakfast?');

        Http::assertSentCount(2);
        $sent = Http::recorded()[1][0];
        $prompt = json_decode($sent['input'], true);
        $this->assertSame('And breakfast?', $prompt['question']);
        $this->assertSame([['role' => 'visitor', 'text' => 'When does check-in start?'], ['role' => 'business', 'text' => 'Check-in starts at 2 pm.']], $prompt['conversation']);
        $this->assertStringContainsString('untrusted', $sent['instructions']);
    }

    public function test_asking_for_a_person_hands_over_once_and_alerts_the_team_without_the_ai(): void
    {
        Mail::fake();
        Http::fake();
        $token = $this->startChat();
        $this->say($token, 'Can I talk to a real person please?')->assertOk();
        $this->say($token, 'It is about a group booking.')->assertOk();

        Http::assertNothingSent();
        $chat = $this->chat();
        $this->assertSame('human', $chat->mode);
        $this->assertNotNull($chat->needs_person_at);
        $this->assertSame(1, DB::table('ai_chat_messages')->where('role', 'system')->count());
        $this->assertSame(WebChats::DEFAULT_HANDOVER, DB::table('ai_chat_messages')->where('role', 'system')->value('body'));
        Mail::assertQueued(WebChatAlertMail::class, 1);
        Mail::assertQueued(WebChatAlertMail::class, fn ($m) => $m->hasTo('owner@example.test') && $m->kind === 'person' && str_contains($m->link, $chat->id));

        // A later message alerts again, at most once every three minutes.
        $this->travel(4)->minutes();
        $this->say($token, 'Hello?')->assertOk();
        $this->say($token, 'Anyone there?')->assertOk();
        Mail::assertQueued(WebChatAlertMail::class, 2);
        Mail::assertQueued(WebChatAlertMail::class, fn ($m) => $m->kind === 'message' && $m->preview === 'Hello?');

        // The button does the same and does not add a second handover message.
        $this->withToken($token)->postJson($this->url('person'))->assertOk();
        $this->assertSame(1, DB::table('ai_chat_messages')->where('role', 'system')->count());
    }

    public function test_no_answer_and_ai_failures_become_a_friendly_handover(): void
    {
        Mail::fake();
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'provider down: internal detail']], 500)]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();

        $state = $this->poll($token);
        $this->assertSame(['visitor', 'system'], array_column($state['messages'], 'role'));
        $this->assertStringNotContainsString('provider', json_encode($state));
        $this->assertSame('human', $state['mode']);
        $this->assertSame('100', AiCredits::display($this->credits->account($this->workspace->id)->balance));

        // The knowledge does not say: the AI says so, and the visitor still gets a person.
        DB::table('ai_chats')->delete();
        DB::table('ai_credentials')->update(['cooldown_until' => null]);
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['api.openai.com/*' => Http::response($this->aiKind('unknown'))]);
        $token = $this->startChat();
        $this->say($token, 'Is there a helipad?')->assertOk();
        Http::assertSentCount(1);
        $this->assertSame('human', $this->chat()->mode);
        $this->assertSame(['visitor', 'system'], array_column($this->poll($token)['messages'], 'role'));
        Mail::assertQueued(WebChatAlertMail::class, 2);
    }

    public function test_quick_messages_get_one_reply_and_a_person_taking_over_stops_the_ai(): void
    {
        Queue::fake([AnswerWebChat::class]);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $token = $this->startChat();
        foreach (['Hi', 'I am arriving tomorrow', 'When does check-in start?'] as $text) {
            $this->say($token, $text)->assertOk();
        }
        $this->assertTrue($this->poll($token)['typing']);
        $jobs = Queue::pushed(AnswerWebChat::class);
        $this->assertCount(3, $jobs);
        foreach ($jobs as $job) {
            $job->handle(app(WebChats::class), app(ChatPlayground::class));
        }
        Http::assertSentCount(1);
        $this->assertSame("Hi\nI am arriving tomorrow\nWhen does check-in start?", json_decode(Http::recorded()[0][0]['input'], true)['question']);
        $this->assertSame(1, DB::table('ai_chat_messages')->where('role', 'ai')->count());

        // A team member replies while the AI is still working: the AI's answer is thrown away.
        $this->say($token, 'Is breakfast included?')->assertOk();
        $job = Queue::pushed(AnswerWebChat::class)->last();
        $this->post('/ai/inbox/chats/'.$this->chat()->id.'/reply', ['text' => 'Yes, breakfast is included.'])->assertRedirect();
        $job->handle(app(WebChats::class), app(ChatPlayground::class));
        Http::assertSentCount(1);
        $chat = $this->chat();
        $this->assertSame('human', $chat->mode);
        $this->assertSame($this->owner->id, (int) $chat->assigned_user_id);
        $state = $this->poll($token);
        $this->assertSame('agent', end($state['messages'])['role']);
        $this->assertSame('Asha', end($state['messages'])['author']);
        $this->assertFalse($state['typing']);
    }

    public function test_an_answer_is_discarded_when_a_person_takes_over_during_the_ai_call(): void
    {
        $chatId = null;
        Http::fake(function () use (&$chatId) {
            DB::table('ai_chats')->where('id', $chatId)->update(['mode' => 'human']);

            return Http::response($this->aiReply());
        });
        $token = $this->startChat();
        $chatId = $this->chat()->id;
        $this->say($token, 'When does check-in start?')->assertOk();
        Http::assertSentCount(1);
        $this->assertSame(0, DB::table('ai_chat_messages')->where('role', 'ai')->count());
    }

    public function test_visitor_details_are_asked_once_and_required_ones_block_further_messages(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(['enabled' => true, 'ask_email' => 'required', 'ask_name' => 'off']), $this->deploymentId);
        $token = $this->startChat();
        $this->assertFalse($this->poll($token)['details']['needed']);
        $this->say($token, 'When does check-in start?')->assertOk();

        $details = $this->poll($token)['details'];
        $this->assertSame(['email' => 'required'], $details['fields']);
        $this->assertTrue($details['blocking']);
        $this->say($token, 'Hello again')->assertStatus(422);
        $this->withToken($token)->postJson($this->url('details'), ['email' => 'not-an-email'])->assertStatus(422);
        $this->withToken($token)->postJson($this->url('details'), ['email' => 'Guest@Example.TEST', 'name' => 'Ignored'])->assertOk();
        $this->assertSame('guest@example.test', $this->chat()->visitor_email);
        $this->assertNull($this->chat()->visitor_name);
        $this->assertFalse($this->poll($token)['details']['needed']);
        $this->say($token, 'Hello again')->assertOk();
    }

    public function test_a_wrong_secret_another_bot_or_a_paused_bot_opens_nothing_and_visitors_can_delete(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();
        $this->withToken(Str::random(48))->postJson($this->url('poll'))->assertUnauthorized();
        $this->withToken($token)->postJson('/widget/'.Str::uuid().'/chat/poll')->assertUnauthorized();
        $this->postJson($this->url('start'), ['origin' => 'https://evil.example', 'consent' => 1])->assertForbidden();
        $this->postJson($this->url('start'), ['origin' => self::ORIGIN])->assertStatus(422);

        $this->withToken($token)->postJson($this->url('forget'))->assertOk();
        $this->assertSame(0, DB::table('ai_chats')->count());
        $this->assertSame(0, DB::table('ai_chat_messages')->count());
        $this->withToken($token)->postJson($this->url('poll'))->assertUnauthorized();

        $token = $this->startChat();
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(), $this->deploymentId);
        $this->withToken($token)->postJson($this->url('poll'))->assertNotFound();
    }

    public function test_a_saved_chat_carries_on_after_the_bot_settings_are_saved(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $token = $this->startChat();
        $old = $this->chat()->widget_session_id;
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(['enabled' => true, 'greeting' => 'Welcome!']), $this->deploymentId);
        $this->say($token, 'When does check-in start?')->assertOk();
        $this->assertSame('ai', DB::table('ai_chat_messages')->orderByDesc('id')->value('role'));
        $this->assertNotSame($old, $this->chat()->widget_session_id);
    }

    public function test_with_the_ai_off_every_chat_goes_to_the_team(): void
    {
        Mail::fake();
        Http::fake();
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(['enabled' => true, 'ai_replies' => false, 'handover_message' => 'We will reply within the hour.']), $this->deploymentId);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();
        Http::assertNothingSent();
        $this->assertSame('We will reply within the hour.', DB::table('ai_chat_messages')->where('role', 'system')->value('body'));
        Mail::assertQueued(WebChatAlertMail::class, 1);
    }

    public function test_with_the_inbox_switched_off_nobody_is_promised_a_person(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::sequence()->push($this->aiKind('unknown'))->push($this->aiReply())]);
        DB::table('ai_assistants')->update(['contact' => 'desk@example.test', 'share_contact' => true]);
        $tools = app(\App\Services\ToolSwitches::class);
        $keys = \App\Platform\ToolCatalog::keys();
        $token = $this->startChat();
        $this->assertTrue($this->poll($token)['person']);
        $this->withToken($token)->postJson($this->url('person'))->assertOk();
        $this->assertSame('human', $this->chat()->mode);

        $tools->save($keys, array_values(array_diff($keys, ['inbox'])), $this->owner->id);
        $this->get('/ai/inbox')->assertOk(); // This suite runs without middleware; blocking is tested in ToolSwitchesTest.
        $this->get('/widget/'.$this->deploymentId.'?origin='.urlencode(self::ORIGIN))->assertOk()->assertDontSee('You can ask for a person')->assertDontSee('data-quick-type="person"', false);
        $this->withToken($token)->postJson($this->url('person'))->assertNotFound();

        // The AI takes the waiting chat back. What it cannot answer gets the contact details instead of a promise.
        $this->say($token, 'Do you have a pool?')->assertOk();
        $state = $this->poll($token);
        $this->assertSame(['ai', false, []], [$state['mode'], $state['person'], $state['teams']]);
        $this->assertSame(WebChats::NO_PERSON.' desk@example.test', end($state['messages'])['text']);
        $this->assertNull($this->chat()->needs_person_at);
        $this->say($token, 'When is check-in?')->assertOk();
        $this->assertSame('ai', collect($this->poll($token)['messages'])->last()['role']);
        $this->say($token, 'I want to talk to a person')->assertOk();
        $this->assertStringStartsWith(WebChats::NO_PERSON, collect($this->poll($token)['messages'])->last()['text']);

        // Without AI replies there is nobody left to answer.
        DB::table('ai_deployments')->update(['ai_replies' => false]);
        $this->get('/widget/'.$this->deploymentId.'?origin='.urlencode(self::ORIGIN))->assertNotFound();
        $this->get('/widget/'.$this->deploymentId.'/launcher?origin='.urlencode(self::ORIGIN))->assertNotFound();
        $tools->save($keys, $keys, $this->owner->id);
        $this->get('/widget/'.$this->deploymentId.'?origin='.urlencode(self::ORIGIN))->assertOk();
    }

    public function test_the_inbox_is_for_the_workspace_team_only_and_its_actions_work(): void
    {
        Mail::fake();
        Http::fake();
        $token = $this->startChat();
        $this->say($token, 'Talk to a person: <script>alert(1)</script>')->assertOk();
        $chat = $this->chat();

        $page = $this->withoutVite()->get('/ai/inbox?filter=waiting&chat='.$chat->id)->assertOk()->assertSee('Waiting for a person')->assertSee('&lt;script&gt;', false)->assertDontSee('<script>alert(1)</script>', false);
        $this->assertStringContainsString(route('ai.inbox.poll', $chat->id), $page->getContent());
        $poll = $this->getJson('/ai/inbox/chats/'.$chat->id.'/poll?after=0')->assertOk()->json();
        $this->assertStringContainsString('&lt;script&gt;', $poll['html']);
        $this->get('/ai/inbox/list?workspace='.$this->workspace->id.'&filter=waiting')->assertOk()->assertSee('Talk to a person');
        $this->get('/ai/inbox/list?workspace='.$this->workspace->id.'&filter=ai')->assertOk()->assertSee('No chats match.');

        // Someone outside the workspace, platform staff included, sees nothing.
        foreach (['stranger@example.test' => 'customer_owner', 'staff@example.test' => 'super_admin'] as $email => $role) {
            $other = User::create(['name' => 'Other', 'email' => $email, 'password' => 'password', 'role' => $role]);
            $this->actingAs($other);
            $this->get('/ai/inbox?workspace='.$this->workspace->id)->assertNotFound();
            $this->getJson('/ai/inbox/chats/'.$chat->id.'/poll')->assertNotFound();
            $this->post('/ai/inbox/chats/'.$chat->id.'/reply', ['text' => 'hi'])->assertNotFound();
            $this->delete('/ai/inbox/chats/'.$chat->id)->assertNotFound();
        }
        $member = User::where('email', 'stranger@example.test')->first();
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $member->id, 'role' => 'member', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($member)->getJson('/ai/inbox/chats/'.$chat->id.'/poll')->assertOk();

        $this->actingAs($this->owner);
        $this->post('/ai/inbox/chats/'.$chat->id.'/assign', ['user_id' => $member->id])->assertRedirect();
        $this->assertSame($member->id, (int) $this->chat()->assigned_user_id);
        $this->post('/ai/inbox/chats/'.$chat->id.'/assign', ['user_id' => 999])->assertStatus(422);
        $this->post('/ai/inbox/chats/'.$chat->id.'/mode', ['mode' => 'ai'])->assertRedirect();
        $this->assertSame('ai', $this->chat()->mode);
        $this->assertSame(WebChats::BACK_TO_AI, DB::table('ai_chat_messages')->orderByDesc('id')->value('body'));
        $this->post('/ai/inbox/chats/'.$chat->id.'/status', ['status' => 'closed'])->assertRedirect();
        $this->assertSame('closed', $this->chat()->status);
        // A closed chat opens again when the visitor writes.
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->say($token, 'When does check-in start?')->assertOk();
        $this->assertSame('open', $this->chat()->status);
        $this->delete('/ai/inbox/chats/'.$chat->id)->assertRedirect();
        $this->assertSame(0, DB::table('ai_chats')->count());
    }

    public function test_a_refused_save_keeps_what_was_typed_and_explains_it_once(): void
    {
        $page = '/ai/assistants/'.$this->assistantId.'/deployments';
        $data = $this->deploymentData(['_form' => $this->deploymentId, 'title' => 'Typed </script> title', 'quick_replies' => [['type' => '', 'label' => 'Call us', 'value' => 'x']]]);
        unset($data['consent']);
        $this->from($page)->put($page.'/'.$this->deploymentId, $data)->assertRedirect($page)->assertSessionHasErrors(['quick_replies.0.type', 'consent']);
        $messages = session('errors')->all();
        $this->assertContains('The quick reply type field is required.', $messages);
        $this->assertContains('Tick the box that allows visitor questions to be sent to the AI provider.', $messages);
        $this->withoutVite()->get($page)->assertOk()->assertSee('name="_form" value="'.$this->deploymentId.'"', false)->assertSee('name="_form" value="new"', false);

        // The two shared pieces: the messages belong to one form, and what was typed cannot break out of its script.
        session()->put('_old_input', $data + ['_token' => 'secret-token']);
        request()->setLaravelSession(session()->driver());
        $this->withViewErrors(['title' => $messages]);
        $this->view('partials.form-errors', ['form' => $this->deploymentId])->assertSee('data-form-errors', false)->assertSee('The quick reply type field is required.');
        $this->view('partials.form-errors', ['form' => 'new'])->assertDontSee('data-form-errors', false);
        $this->view('partials.form-errors', ['form' => null])->assertDontSee('data-form-errors', false);
        $html = (string) $this->view('partials.old-input')->assertDontSee('secret-token')->assertDontSee('Typed </script> title', false);
        preg_match('/data-old-input>(.*?)<\/script>/s', $html, $m);
        $old = json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(['Typed </script> title', 'Call us', $this->deploymentId], [$old['title'], $old['quick_replies'][0]['label'], $old['_form']]);
    }

    public function test_quick_replies_are_saved_safely_and_shown_in_the_widget(): void
    {
        $url = '/ai/assistants/'.$this->assistantId.'/deployments/'.$this->deploymentId;
        $base = $this->deploymentData(['enabled' => 1]);
        $this->from($url)->put($url, $base + ['quick_replies' => [['type' => 'link', 'label' => 'Bad', 'value' => 'javascript:alert(1)']]])->assertSessionHasErrors('quick_replies.0.value');
        $this->put($url, $base + ['quick_replies' => [
            ['type' => 'link', 'label' => 'Book a <visit>', 'value' => 'https://example.test/book/hotel'],
            ['type' => 'message', 'label' => 'Prices', 'value' => ''],
            ['type' => 'person', 'label' => 'Talk to a person', 'value' => 'ignored'],
            ['type' => 'message', 'label' => '', 'value' => 'dropped'],
        ]])->assertRedirect();
        $saved = WebChats::quickReplies(DB::table('ai_deployments')->first());
        $this->assertSame([
            ['type' => 'link', 'label' => 'Book a <visit>', 'value' => 'https://example.test/book/hotel'],
            ['type' => 'message', 'label' => 'Prices', 'value' => 'Prices'],
            ['type' => 'person', 'label' => 'Talk to a person', 'value' => ''],
        ], $saved);
        $this->get('/widget/'.$this->deploymentId.'?origin='.urlencode(self::ORIGIN))->assertOk()
            ->assertSee('<a href="https://example.test/book/hotel" target="_blank" rel="noopener noreferrer nofollow">Book a &lt;visit&gt;</a>', false)
            ->assertSee('data-quick-type="person"', false);
    }

    public function test_old_chats_are_deleted_after_the_retention_period(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $this->say($this->startChat(), 'When does check-in start?');
        DB::table('ai_chats')->update(['last_message_at' => now()->subDays(config('ai_widget.chat_retention_days') + 1)]);
        $this->say($this->startChat(), 'Hello');
        $this->artisan('ai:prune-chats')->assertSuccessful();
        $this->assertSame(1, DB::table('ai_chats')->count());
        $this->assertSame(['Hello'], DB::table('ai_chat_messages')->where('role', 'visitor')->pluck('body')->all());
    }

    public function test_asking_for_a_person_is_recognised_in_common_phrasing(): void
    {
        foreach (['Can I talk to a person?', 'speak with someone please', 'I want a real person', 'human please', 'customer service'] as $text) {
            $this->assertTrue(WebChats::wantsPerson($text), $text);
        }
        foreach (['Customer support please', 'I need customer service'] as $text) {
            $this->assertTrue(WebChats::wantsPerson($text), $text);
        }
        foreach (['When does check-in start?', 'Is the person count per room?', 'I am a travel agent', 'What are your customer service hours?', 'customer service number?'] as $text) {
            $this->assertFalse(WebChats::wantsPerson($text), $text);
        }
    }

    // ---- What the owner decides about the assistant ------------------------------------------

    public function test_name_tone_language_and_instructions_reach_the_ai_and_contact_details_only_when_shared(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $save = ['workspace' => $this->workspace->id, 'name' => 'Asha', 'language' => 'Hindi', 'tone' => 'concise', 'purpose' => 'Help guests', 'instructions' => 'Suggest the lake view room.', 'contact' => 'desk@hotel.example', 'active' => 1];
        $this->put('/ai/assistants/'.$this->assistantId, $save)->assertRedirect()->assertSessionHasNoErrors();
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?');
        $sent = json_decode(Http::recorded()[0][0]['input'], true);
        $this->assertSame(['name' => 'Asha', 'language' => 'Hindi', 'tone' => 'concise', 'purpose' => 'Help guests', 'instructions' => 'Suggest the lake view room.'], $sent['assistant']);
        $this->assertStringNotContainsString('desk@hotel.example', json_encode($sent));
        // Visitors see its name, and always that it is an AI.
        $this->assertSame('Asha · AI assistant', collect($this->poll($token)['messages'])->firstWhere('role', 'ai')['author']);

        $this->put('/ai/assistants/'.$this->assistantId, $save + ['share_contact' => 1])->assertSessionHasNoErrors();
        $this->say($token, 'How can I reach you?');
        $this->assertSame(['source_id' => 'contact', 'version_id' => null, 'title' => 'Contact details', 'text' => 'desk@hotel.example'], collect(json_decode(Http::recorded()[1][0]['input'], true)['sources'])->last());
        $this->withoutVite()->get('/ai/assistants')->assertOk()->assertSee('Suggest the lake view room.')->assertSee('How it should behave');
    }

    public function test_greetings_and_open_questions_get_a_reply_instead_of_a_handover(): void
    {
        Mail::fake();
        Http::fakeSequence('api.openai.com/*')->push($this->aiKind('greeting', 'Hello! How can I help?'))->push($this->aiKind('clarify', 'Sure. What would you like to know?'))
            ->push($this->aiKind('greeting', str_repeat('Our rooms cost 100. ', 40)));
        $token = $this->startChat();
        $this->say($token, 'hi');
        $this->say($token, 'I have a question');
        $this->assertSame('ai', $this->chat()->mode);
        $this->assertSame(['Hello! How can I help?', 'Sure. What would you like to know?'], DB::table('ai_chat_messages')->where('role', 'ai')->orderBy('id')->pluck('body')->all());
        // A long "greeting" is not one. Facts without a source are never shown.
        $this->say($token, 'thanks');
        $this->assertSame('human', $this->chat()->mode);
        $this->assertDatabaseMissing('ai_chat_messages', ['body' => trim(str_repeat('Our rooms cost 100. ', 40))]);
    }

    public function test_a_visitor_waits_while_others_are_answered_instead_of_being_handed_over(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        Queue::fake([AnswerWebChat::class]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?');
        config(['ai_widget.concurrent_requests' => 0]);
        $id = (int) DB::table('ai_chat_messages')->max('id');
        $chats = app(WebChats::class);
        $chats->answer($id, app(ChatPlayground::class));
        Queue::assertPushed(AnswerWebChat::class, fn ($job) => $job->messageId === $id && $job->waits === 1 && $job->delay !== null);
        $this->assertSame('ai', $this->chat()->mode);
        $this->assertTrue($this->poll($token)['typing']);
        Http::assertNothingSent();

        // Its turn comes: answered as usual. After too many waits it goes to the team.
        config(['ai_widget.concurrent_requests' => 2]);
        $chats->answer($id, app(ChatPlayground::class), 1);
        $this->assertSame('ai', DB::table('ai_chat_messages')->orderByDesc('id')->value('role'));
        config(['ai_widget.concurrent_requests' => 0]);
        $this->say($token, 'And breakfast?');
        $chats->answer((int) DB::table('ai_chat_messages')->max('id'), app(ChatPlayground::class), WebChats::BUSY_TRIES);
        $this->assertSame('human', $this->chat()->mode);
    }

    public function test_a_crashed_reply_goes_to_the_team_once(): void
    {
        Mail::fake();
        Queue::fake([AnswerWebChat::class]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?');
        $job = new AnswerWebChat((int) DB::table('ai_chat_messages')->max('id'));
        $job->failed(new \RuntimeException('worker stopped'));
        $job->failed(new \RuntimeException('worker stopped'));
        $chat = $this->chat();
        $this->assertSame(['human', null], [$chat->mode, $chat->ai_typing_at]);
        $this->assertNotNull($chat->needs_person_at);
        $this->assertSame(1, DB::table('ai_chat_messages')->where('role', 'system')->count());
        Mail::assertQueued(WebChatAlertMail::class, 1);
    }

    public function test_a_long_saved_chat_is_not_stopped_by_the_short_session_limit(): void
    {
        config(['ai_widget.session_questions' => 1]);
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $token = $this->startChat();
        foreach (['When does check-in start?', 'When is check-in?', 'Check-in time?'] as $text) {
            $this->say($token, $text);
        }
        $this->assertSame(3, DB::table('ai_chat_messages')->where('role', 'ai')->count());
        // The cost stays with the chat after its visitor session is replaced.
        DB::table('ai_chats')->update(['widget_session_id' => null]);
        $this->assertSame('1.2', AiCredits::display(app(\App\Services\Ai\ChatCostGuard::class)->chatUsed($this->chat())));
    }

    public function test_closing_tells_the_visitor_and_writing_again_puts_the_chat_back_in_waiting(): void
    {
        Mail::fake();
        $token = $this->startChat();
        $this->say($token, 'human please');
        $id = $this->chat()->id;
        $this->post('/ai/inbox/chats/'.$id.'/reply', ['text' => 'All sorted.'])->assertRedirect();
        $this->post('/ai/inbox/chats/'.$id.'/status', ['status' => 'closed'])->assertRedirect();
        $state = $this->poll($token);
        $this->assertSame(['closed', WebChats::CLOSED], [$state['status'], last($state['messages'])['text']]);
        $this->say($token, 'One more thing')->assertOk();
        $this->say($token, 'It is urgent')->assertOk();
        $this->assertSame('open', $this->chat()->status);
        $this->assertNotNull($this->chat()->needs_person_at);
        $this->withoutVite()->get('/ai/inbox?filter=waiting')->assertOk()->assertSee('title="Messages without a reply">2</span>', false);

        // Opened again by the team with the visitor's message still unanswered.
        $this->post('/ai/inbox/chats/'.$id.'/status', ['status' => 'closed']);
        $this->assertNull($this->chat()->needs_person_at);
        $this->post('/ai/inbox/chats/'.$id.'/status', ['status' => 'open']);
        $this->assertNotNull($this->chat()->needs_person_at);
    }

    public function test_phone_and_own_questions_are_asked_checked_and_shown_to_the_team(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $save = fn (array $fields) => $this->put('/ai/assistants/'.$this->assistantId.'/deployments/'.$this->deploymentId, $this->deploymentData(['enabled' => 1, 'ask_name' => 'off', 'ask_email' => 'off', 'ask_phone' => 'optional', 'fields' => $fields]));
        $save([['label' => 'Room type', 'type' => 'choice', 'options' => 'Single']])->assertSessionHasErrors('fields.0.options');
        session()->forget('errors');
        $save([['label' => '', 'type' => 'text'], ['label' => 'Booking number', 'type' => 'text', 'required' => 1], ['label' => 'Room type', 'type' => 'choice', 'options' => 'Single, Double']])->assertSessionHasNoErrors();
        $this->get('/widget/'.$this->deploymentId.'?origin='.urlencode(self::ORIGIN))->assertOk()->assertSee('Booking number')->assertSee('<option>Double</option>', false);

        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();
        $this->assertSame(['fields' => ['phone' => 'optional', 'f1' => 'required', 'f2' => 'optional'], 'needed' => true, 'blocking' => true], $this->poll($token)['details']);
        $details = fn (array $d) => $this->withToken($token)->postJson($this->url('details'), $d);
        $details([])->assertStatus(422);
        $details(['f1' => 'A-12', 'f2' => 'Penthouse'])->assertStatus(422);
        $details(['f1' => 'A-12', 'phone' => 'call me'])->assertStatus(422);
        $details(['f1' => '<b>A-12</b>', 'f2' => 'Double', 'phone' => '+91 98765 43210', 'visitor_email' => 'x@example.com'])->assertOk();
        $chat = $this->chat();
        $this->assertSame(['+91 98765 43210', ['Booking number' => 'A-12', 'Room type' => 'Double'], null], [$chat->visitor_phone, json_decode($chat->visitor_fields, true), $chat->visitor_email]);
        $this->withoutVite()->get('/ai/inbox?filter=all&chat='.$chat->id)->assertOk()->assertSee('tel:+919876543210', false)->assertSee('Booking number')->assertSee('A-12');
        $this->withoutVite()->get('/ai/assistants/'.$this->assistantId.'/deployments')->assertOk()->assertSee('value="Single, Double"', false);
    }

    public function test_the_chat_button_follows_the_settings_and_disappears_when_paused(): void
    {
        $update = '/ai/assistants/'.$this->assistantId.'/deployments/'.$this->deploymentId;
        $look = fn (string $origin = self::ORIGIN) => $this->getJson('/widget/'.$this->deploymentId.'/launcher?origin='.urlencode($origin));
        $look()->assertOk()->assertHeader('Access-Control-Allow-Origin', '*')->assertExactJson(['label' => 'Chat with us', 'position' => 'right', 'accent' => '#075b50', 'on' => '#ffffff']);
        $look('https://evil.example')->assertNotFound();
        $this->put($update, $this->deploymentData(['enabled' => 1, 'title' => 'Lake Hotel', 'subtitle' => 'We are here to help', 'launcher_label' => 'Ask us', 'position' => 'left', 'own_colour' => 1, 'accent' => '#FFD400']))->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Cache::flush();
        // Yellow needs dark text on it, and a darker shade where it is the text.
        $look()->assertExactJson(['label' => 'Ask us', 'position' => 'left', 'accent' => '#ffd400', 'on' => '#172b36']);
        $this->get('/widget/'.$this->deploymentId.'?origin='.urlencode(self::ORIGIN))->assertOk()->assertSee('Lake Hotel')->assertSee('We are here to help')->assertSee('data-accent="#ffd400" data-on="#172b36"', false);
        $this->put($update, $this->deploymentData(['accent' => 'red;}']))->assertSessionHasErrors('accent');
        session()->forget('errors');

        $this->put($update, $this->deploymentData())->assertSessionHasNoErrors();
        \Illuminate\Support\Facades\Cache::flush();
        $look()->assertNotFound()->assertHeader('Access-Control-Allow-Origin', '*');
        $this->getJson('/widget/'.Str::uuid().'/launcher?origin='.urlencode(self::ORIGIN))->assertNotFound();
    }

    public function test_live_chat_without_the_ai_needs_no_published_knowledge(): void
    {
        DB::table('ai_assistants')->update(['active_release_id' => null]);
        $this->postJson($this->url('start'), ['origin' => self::ORIGIN, 'consent' => 1])->assertForbidden();
        DB::table('ai_deployments')->update(['ai_replies' => false]);
        $token = $this->startChat();
        $this->say($token, 'Hello')->assertOk();
        $this->assertSame('human', $this->chat()->mode);
    }

    // ---- Business hours, teams, alerts and push ----------------------------------------------

    private function member(string $name, string $email, string $role = 'editor'): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => 'customer_owner']);
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $user->id, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function team(string $name, array $members, bool $public = true): string
    {
        $this->actingAs($this->owner)->post('/ai/inbox/teams?workspace='.$this->workspace->id, ['name' => $name, 'public' => $public ? 1 : 0, 'members' => array_map(fn ($u) => $u->id, $members)])->assertRedirect();

        return (string) DB::table('ai_chat_teams')->where('name', $name)->value('id');
    }

    public function test_business_hours_know_open_closed_night_shifts_and_read_well(): void
    {
        $h = new \App\Services\Ai\BusinessHours(['mon' => ['09:00', '18:00'], 'tue' => ['09:00', '18:00'], 'wed' => ['09:00', '18:00'], 'fri' => ['22:00', '06:00']], 'Asia/Kolkata');
        $at = fn (string $utc) => \Carbon\CarbonImmutable::parse($utc, 'UTC');
        $this->assertTrue($h->open($at('2027-01-04 04:00')));   // Mon 09:30 IST
        $this->assertFalse($h->open($at('2027-01-04 13:00')));  // Mon 18:30 IST
        $this->assertFalse($h->open($at('2027-01-07 05:00')));  // Thu: closed
        $this->assertTrue($h->open($at('2027-01-08 17:00')));   // Fri 22:30 IST
        $this->assertTrue($h->open($at('2027-01-09 00:00')));   // Sat 05:30 IST, still Friday's shift
        $this->assertFalse($h->open($at('2027-01-09 01:00')));  // Sat 06:30 IST
        $this->assertSame('Mon–Wed 09:00–18:00, Fri 22:00–06:00 (Asia/Kolkata)', $h->summary());
        $this->assertTrue((new \App\Services\Ai\BusinessHours(null, 'UTC'))->open());
        $this->assertFalse((new \App\Services\Ai\BusinessHours([], 'UTC'))->open());
    }

    public function test_outside_hours_a_visitor_asking_for_a_person_gets_the_hours_once_every_six_hours(): void
    {
        Mail::fake();
        Http::fake();
        $days = array_fill_keys(['mon', 'tue', 'wed', 'thu', 'fri'], ['open' => 1, 'from' => '09:00', 'to' => '18:00']);
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(['enabled' => true, 'hours_enabled' => true, 'hours' => $days, 'timezone' => 'Asia/Kolkata', 'offline_message' => 'Back {hours}.']), $this->deploymentId);
        \Illuminate\Support\Carbon::setTestNow('2027-01-09 06:00:00'); // Saturday
        $token = $this->startChat();
        $this->assertSame('Mon–Fri 09:00–18:00 (Asia/Kolkata)', $this->poll($token)['away']);
        $this->say($token, 'Can I talk to a person?')->assertOk();
        $this->say($token, 'Hello?')->assertOk();
        $notes = DB::table('ai_chat_messages')->where('role', 'system')->pluck('body')->all();
        $this->assertSame(['Back Mon–Fri 09:00–18:00 (Asia/Kolkata).'], $notes);
        Mail::assertQueued(WebChatAlertMail::class, fn ($m) => $m->kind === 'person'); // The team still hears about it.

        \Illuminate\Support\Carbon::setTestNow('2027-01-09 12:30:00');
        $this->say($token, 'Still there?')->assertOk();
        $this->assertSame(2, DB::table('ai_chat_messages')->where('role', 'system')->count());

        \Illuminate\Support\Carbon::setTestNow('2027-01-11 05:00:00'); // Monday 10:30 IST: open, no note.
        $this->assertNull($this->poll($token)['away']);
        $this->say($token, 'Good morning')->assertOk();
        $this->assertSame(2, DB::table('ai_chat_messages')->where('role', 'system')->count());
        \Illuminate\Support\Carbon::setTestNow();
    }

    public function test_hours_need_a_real_time_zone_and_valid_times(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(['hours_enabled' => true, 'hours' => ['mon' => ['open' => 1, 'from' => '09:00', 'to' => '09:00']], 'timezone' => 'Asia/Kolkata']), $this->deploymentId);
    }

    public function test_a_visitor_picks_a_public_team_and_only_that_team_is_alerted(): void
    {
        Mail::fake();
        Http::fake();
        $sales = $this->member('Ravi Sales', 'sales@example.test');
        $this->member('Mia Support', 'support@example.test');
        $salesTeam = $this->team('Sales', [$sales]);
        $hidden = $this->team('Back office', [$this->owner], false);

        $token = $this->startChat();
        $this->assertSame([['id' => $salesTeam, 'name' => 'Sales']], $this->poll($token)['teams']);
        $this->withToken($token)->postJson($this->url('person'), ['team' => $hidden])->assertStatus(422);
        $this->withToken($token)->postJson($this->url('person'), ['team' => $salesTeam])->assertOk();

        $this->assertSame($salesTeam, $this->chat()->team_id);
        Mail::assertQueued(WebChatAlertMail::class, 1);
        Mail::assertQueued(WebChatAlertMail::class, fn ($m) => $m->hasTo('sales@example.test'));
        $this->assertSame([], $this->poll($token)['teams']); // No picker once a person has it.

        // Only the team (and nobody else) sees it on their badge; a reply clears it.
        $this->assertSame(1, $this->actingAs($sales)->getJson('/ai/inbox/count')->json('count'));
        $this->assertSame(0, $this->actingAs($this->owner)->getJson('/ai/inbox/count')->json('count'));
        $this->actingAs($sales)->post('/ai/inbox/chats/'.$this->chat()->id.'/reply', ['text' => 'Yes, we do!'])->assertRedirect();
        $this->assertSame(0, $this->actingAs($sales)->getJson('/ai/inbox/count')->json('count'));
        $this->travel(1)->minutes();
        $this->say($token, 'Great, for 12 people')->assertOk();
        $this->assertSame(1, $this->actingAs($sales)->getJson('/ai/inbox/count')->json('count'));
        $this->actingAs($sales)->get('/ai/inbox?workspace='.$this->workspace->id.'&filter=teams')->assertOk()->assertSee('Sales');
    }

    public function test_a_team_with_nobody_in_it_alerts_everyone_and_deleting_it_frees_its_chats(): void
    {
        Mail::fake();
        Http::fake();
        $this->member('Mia Support', 'support@example.test');
        $empty = $this->team('Sales', []);
        $token = $this->startChat();
        $this->say($token, 'hi')->assertOk();
        $this->withToken($token)->postJson($this->url('person'), ['team' => $empty])->assertOk();
        Mail::assertQueued(WebChatAlertMail::class, 2);
        $this->actingAs($this->owner)->delete('/ai/inbox/teams/'.$empty.'?workspace='.$this->workspace->id)->assertRedirect();
        $this->assertNull($this->chat()->team_id);
    }

    public function test_only_owners_and_admins_change_teams_and_inbox_assigns_a_team(): void
    {
        $editor = $this->member('Ed Editor', 'editor@example.test');
        $admin = $this->member('Ada Admin', 'admin@example.test', 'admin');
        $outsider = User::create(['name' => 'Out', 'email' => 'out@example.test', 'password' => 'password', 'role' => 'customer_owner']);
        $this->actingAs($editor)->post('/ai/inbox/teams?workspace='.$this->workspace->id, ['name' => 'Sales'])->assertForbidden();
        $this->actingAs($admin)->post('/ai/inbox/teams?workspace='.$this->workspace->id, ['name' => 'Sales', 'members' => [$outsider->id]])->assertSessionHasErrors('members');
        $this->actingAs($admin)->post('/ai/inbox/teams?workspace='.$this->workspace->id, ['name' => 'Sales', 'members' => [$editor->id]])->assertRedirect();
        $this->actingAs($admin)->post('/ai/inbox/teams?workspace='.$this->workspace->id, ['name' => 'sales'])->assertSessionHasErrors('name');
        $team = (string) DB::table('ai_chat_teams')->value('id');
        $this->actingAs($editor)->get('/ai/inbox/settings?workspace='.$this->workspace->id)->assertOk()->assertSee('Ed Editor')->assertDontSee('Add a team');

        $token = $this->startChat();
        $id = $this->chat()->id;
        $this->actingAs($editor)->post('/ai/inbox/chats/'.$id.'/team', ['team_id' => $team])->assertRedirect();
        $this->assertSame($team, $this->chat()->team_id);
        $this->actingAs($editor)->post('/ai/inbox/chats/'.$id.'/team', ['team_id' => (string) Str::uuid()])->assertStatus(422);
        $this->actingAs($outsider)->post('/ai/inbox/chats/'.$id.'/team', ['team_id' => null])->assertNotFound();
        $this->assertNotEmpty($token);
    }

    public function test_alert_settings_and_push_notifications(): void
    {
        Mail::fake();
        $sent = [];
        Http::fake(function ($request) use (&$sent) {
            $sent[] = $request;

            return Http::response('', count($sent) === 1 ? 201 : 410);
        });
        $conf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $ua = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] + (PHP_OS_FAMILY === 'Windows' && is_file($conf) ? ['config' => $conf] : []));
        $ec = openssl_pkey_get_details($ua)['ec'];
        $p256dh = \App\Services\Push\WebPush::b64("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT));
        $auth = \App\Services\Push\WebPush::b64(random_bytes(16));

        // Only real push services, and only well-formed keys.
        foreach (['https://127.0.0.1/push', 'https://evil.example/fcm.googleapis.com', 'http://fcm.googleapis.com/x', 'https://fcm.googleapis.com:8443/x'] as $bad) {
            $this->postJson('/ai/inbox/push', ['endpoint' => $bad, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]])->assertStatus(422);
        }
        $this->postJson('/ai/inbox/push', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => 'short', 'auth' => $auth]])->assertStatus(422);
        $this->postJson('/ai/inbox/push', ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]])->assertOk();
        $this->put('/ai/inbox/alerts', ['email' => 0, 'push' => 1])->assertRedirect();

        $token = $this->startChat();
        $this->say($token, 'I need a human please')->assertOk();
        Mail::assertNothingQueued();
        $this->assertCount(1, $sent);
        $r = $sent[0];
        $this->assertSame('aes128gcm', $r->header('Content-Encoding')[0]);
        $this->assertMatchesRegularExpression('/^vapid t=[\w-]+\.[\w-]+\.[\w-]+, k=[\w-]{87}$/', $r->header('Authorization')[0]);

        // The browser can read it with its own key.
        $body = $r->body();
        $salt = substr($body, 0, 16);
        $as = substr($body, 21, 65);
        $asKey = openssl_pkey_get_public("-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode(hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200').$as), 64, "\n")."-----END PUBLIC KEY-----\n");
        $ecdh = openssl_pkey_derive($asKey, $ua, 32);
        $prkKey = hash_hmac('sha256', $ecdh, \App\Services\Push\WebPush::unb64($auth), true);
        $ikm = hash_hmac('sha256', "WebPush: info\0".\App\Services\Push\WebPush::unb64($p256dh).$as."\x01", $prkKey, true);
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $cek = substr(hash_hmac('sha256', "Content-Encoding: aes128gcm\0\x01", $prk, true), 0, 16);
        $nonce = substr(hash_hmac('sha256', "Content-Encoding: nonce\0\x01", $prk, true), 0, 12);
        $cipher = substr($body, 86);
        $plain = openssl_decrypt(substr($cipher, 0, -16), 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, substr($cipher, -16));
        $message = json_decode(rtrim($plain, "\x02"), true);
        $this->assertSame('A visitor wants a person', $message['title']);
        $this->assertStringContainsString($this->chat()->id, $message['url']);

        // A browser that unsubscribed (410) is forgotten.
        app(\App\Services\Push\WebPush::class)->send($this->owner->id, ['title' => 'x', 'body' => 'y', 'url' => '/', 'tag' => 't']);
        $this->assertSame(0, DB::table('web_push_subscriptions')->count());
    }

    // ---- AI cost control ----------------------------------------------------------------------

    public function test_a_chat_over_its_ai_reply_cap_goes_to_the_team_quietly(): void
    {
        Mail::fake();
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        DB::table('ai_deployments')->where('id', $this->deploymentId)->update(['chat_ai_replies' => 2]);
        $token = $this->startChat();
        foreach (['When does check-in start?', 'And breakfast?'] as $q) {
            $this->say($token, $q)->assertOk();
            $this->travel(15)->seconds();
        }
        $this->say($token, 'One more question')->assertOk();
        Http::assertSentCount(2);
        $chat = $this->chat();
        $this->assertSame('human', $chat->mode);
        // The visitor sees the ordinary handover message, nothing about a limit.
        $this->assertSame(WebChats::DEFAULT_HANDOVER, DB::table('ai_chat_messages')->where('role', 'system')->value('body'));
        Mail::assertQueued(WebChatAlertMail::class, fn ($m) => $m->kind === 'person');
    }

    public function test_one_visitor_is_capped_per_hour_across_chats_without_storing_their_address(): void
    {
        Mail::fake();
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        DB::table('ai_deployments')->where('id', $this->deploymentId)->update(['visitor_hourly_replies' => 1]);
        $first = $this->startChat();
        $this->say($first, 'When does check-in start?')->assertOk();
        $this->travel(15)->seconds();
        $second = $this->startChat();
        $this->say($second, 'When is breakfast?')->assertOk();
        Http::assertSentCount(1);
        $chats = DB::table('ai_chats')->orderBy('created_at')->get();
        $this->assertSame($chats[0]->visitor_hash, $chats[1]->visitor_hash);
        $this->assertSame(64, strlen($chats[0]->visitor_hash));
        $this->assertStringNotContainsString('127.0.0.1', json_encode($chats));
        $this->assertSame(['ai', 'human'], $chats->pluck('mode')->all());

        // A new hour (on a new day the hash changes too) answers again.
        $this->travel(61)->minutes();
        $third = $this->startChat();
        $this->say($third, 'What time does check-in start?')->assertOk();
        Http::assertSentCount(2);
    }

    public function test_the_owner_is_warned_at_80_percent_and_when_the_budget_runs_out_once_a_month(): void
    {
        Mail::fake();
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();
        Mail::assertNotQueued(\App\Mail\ChatBudgetMail::class); // 0.4 of 100 credits.
        $guard = app(\App\Services\Ai\ChatCostGuard::class);
        $charged = (int) DB::table('ai_requests')->value('charged');
        $this->assertSame($charged, $guard->monthUsed(DB::table('ai_deployments')->where('id', $this->deploymentId)->first()));
        $this->assertSame($charged, $guard->chatUsed($this->chat()));

        config(['ai_widget.request_credits' => '0.000001']);
        DB::table('ai_deployments')->where('id', $this->deploymentId)->update(['monthly_limit' => intdiv($charged * 100, 85)]);
        $guard->afterReply($this->deploymentId);
        $guard->afterReply($this->deploymentId);
        Mail::assertQueued(\App\Mail\ChatBudgetMail::class, 1);
        Mail::assertQueued(\App\Mail\ChatBudgetMail::class, fn ($m) => $m->kind === 'warn' && $m->hasTo('owner@example.test') && $m->used === '0.4');

        DB::table('ai_deployments')->where('id', $this->deploymentId)->update(['monthly_limit' => $charged]);
        $guard->afterReply($this->deploymentId);
        $guard->afterReply($this->deploymentId);
        Mail::assertQueued(\App\Mail\ChatBudgetMail::class, 2);
        Mail::assertQueued(\App\Mail\ChatBudgetMail::class, fn ($m) => $m->kind === 'out');

        // Next month starts fresh.
        $this->travel(1)->months();
        DB::table('ai_requests')->update(['created_at' => now()]);
        $guard->afterReply($this->deploymentId);
        Mail::assertQueued(\App\Mail\ChatBudgetMail::class, 3);
    }

    public function test_caps_are_saved_and_spending_is_shown_to_the_team(): void
    {
        Http::fake(['api.openai.com/*' => Http::response($this->aiReply())]);
        app(WidgetDeployments::class)->save($this->owner, $this->assistantId, $this->deploymentData(['enabled' => true, 'chat_ai_replies' => 12, 'visitor_hourly_replies' => 6]), $this->deploymentId);
        $d = DB::table('ai_deployments')->where('id', $this->deploymentId)->first();
        $this->assertSame([12, 6], [(int) $d->chat_ai_replies, (int) $d->visitor_hourly_replies]);
        $this->post('/ai/assistants/'.$this->assistantId.'/deployments/'.$this->deploymentId, $this->deploymentData(['_method' => 'PUT', 'chat_ai_replies' => 0]))->assertSessionHasErrors('chat_ai_replies');

        $token = $this->startChat();
        $this->say($token, 'When does check-in start?')->assertOk();
        $this->get('/ai/assistants/'.$this->assistantId.'/deployments')->assertOk()->assertSee('This month:')->assertSee('0.4 of 100 credits', false);
        $this->get('/ai/inbox?workspace='.$this->workspace->id.'&chat='.$this->chat()->id)->assertOk()->assertSee('1 reply · 0.4 credits');
    }

    public function test_one_user_keeps_only_their_most_recent_push_browsers(): void
    {
        $push = app(\App\Services\Push\WebPush::class);
        $conf = dirname(PHP_BINARY).'/extras/ssl/openssl.cnf';
        $ec = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1'] + (PHP_OS_FAMILY === 'Windows' && is_file($conf) ? ['config' => $conf] : [])))['ec'];
        $keys = ['p256dh' => \App\Services\Push\WebPush::b64("\x04".str_pad($ec['x'], 32, "\0", STR_PAD_LEFT).str_pad($ec['y'], 32, "\0", STR_PAD_LEFT)), 'auth' => \App\Services\Push\WebPush::b64(random_bytes(16))];
        for ($i = 1; $i <= \App\Services\Push\WebPush::MAX_PER_USER + 3; $i++) {
            $push->subscribe($this->owner->id, ['endpoint' => 'https://fcm.googleapis.com/fcm/send/b'.$i, 'keys' => $keys], 'Browser '.$i);
            $this->travel(1)->seconds();
        }
        $left = DB::table('web_push_subscriptions')->where('user_id', $this->owner->id)->pluck('endpoint');
        $this->assertCount(\App\Services\Push\WebPush::MAX_PER_USER, $left);
        $this->assertNotContains('https://fcm.googleapis.com/fcm/send/b1', $left);
        $this->assertContains('https://fcm.googleapis.com/fcm/send/b13', $left);
    }
}
