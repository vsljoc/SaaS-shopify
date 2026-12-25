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
use Tests\TestCase;

class AiWebChatTest extends TestCase
{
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
        foreach (['2026_12_22_000001_create_ai_platform_tables', '2026_12_20_000002_create_wallet_tables', '2026_11_30_000005_create_billing_foundation', '2026_12_23_000001_create_ai_assistants_and_grants', '2026_12_23_000003_add_ai_playground', '2026_12_23_000004_create_ai_deployments', '2026_12_23_000002_create_ai_knowledge', '2026_12_28_000001_create_ai_web_chats'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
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

    private function deploymentData(array $extra = []): array
    {
        return $extra + ['name' => 'Hotel website', 'origin' => self::ORIGIN, 'greeting' => 'Ask about our hotel.', 'theme' => 'teal', 'position' => 'right', 'daily_limit' => '10', 'monthly_limit' => '100', 'consent' => 1];
    }

    private function aiReply(string $answer = 'Check-in starts at 2 pm.', string $quote = 'Check-in starts at 2 pm.'): array
    {
        return ['status' => 'completed', 'usage' => ['input_tokens' => 2000, 'input_tokens_details' => ['cached_tokens' => 0], 'output_tokens' => 500], 'output' => [['content' => [['type' => 'output_text', 'text' => json_encode(['answered' => true, 'answer' => $answer, 'citations' => [['source_id' => $this->source->id, 'quote' => $quote]]])]]]]];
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

        // Nothing in the knowledge: the AI is not even asked, and the visitor still gets a person.
        DB::table('ai_chats')->delete();
        Http::fake();
        $token = $this->startChat();
        $this->say($token, 'Is there a helipad?')->assertOk();
        Http::assertNothingSent();
        $this->assertSame('human', $this->chat()->mode);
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
        foreach (['When does check-in start?', 'Is the person count per room?', 'I am a travel agent'] as $text) {
            $this->assertFalse(WebChats::wantsPerson($text), $text);
        }
    }
}
