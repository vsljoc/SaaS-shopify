<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\BookingPage;
use App\Services\Ai\ChatBooking;
use App\Services\Ai\WebChats;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/** Chat and calendar together: booking links that carry the visitor's details, and presence in the inbox. */
final class ChatBookingTest extends CalendarTestCase
{
    private BookingPage $page;

    private object $deployment;

    private string $chatId;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000001_create_ai_platform_tables', '2026_12_23_000001_create_ai_assistants_and_grants', '2026_12_23_000003_add_ai_playground',
            '2026_12_23_000004_create_ai_deployments', '2026_12_28_000001_create_ai_web_chats', '2027_01_01_000001_add_chat_teams_hours_alerts',
            '2027_01_02_000001_add_chat_booking_and_presence', '2027_01_03_000001_add_chat_cost_control'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
        $type = $this->eventType(['slug' => 'intro']);
        $this->page = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => 'asha', 'title' => 'Book Asha']);
        $this->page->eventTypes()->sync([$type->id => ['position' => 0]]);

        $assistant = (string) Str::uuid();
        DB::table('ai_assistants')->insert(['id' => $assistant, 'workspace_id' => $this->workspace->id, 'name' => 'Desk', 'purpose' => 'Help', 'created_by' => $this->owner->id, 'created_at' => now(), 'updated_at' => now()]);
        $id = (string) Str::uuid();
        DB::table('ai_deployments')->insert(['id' => $id, 'assistant_id' => $assistant, 'workspace_id' => $this->workspace->id, 'name' => 'Website', 'origin' => 'https://asha.example',
            'verification_token' => Str::random(40), 'verified_at' => now(), 'enabled' => true, 'version' => 1, 'greeting' => 'Hi', 'theme' => 'teal', 'position' => 'right',
            'daily_limit' => 10000000, 'monthly_limit' => 100000000, 'booking_page_id' => $this->page->id, 'booking_event_type_id' => $type->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->deployment = DB::table('ai_deployments')->where('id', $id)->first();
        $this->chatId = (string) Str::uuid();
        DB::table('ai_chats')->insert(['id' => $this->chatId, 'deployment_id' => $id, 'workspace_id' => $this->workspace->id, 'token_hash' => hash('sha256', 'x'),
            'origin' => 'https://asha.example', 'mode' => 'ai', 'status' => 'open', 'visitor_name' => 'Ravi Kumar', 'visitor_email' => 'ravi@example.test',
            'details_at' => now(), 'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    }

    private function chat(): object
    {
        return DB::table('ai_chats')->where('id', $this->chatId)->first();
    }

    public function test_a_booking_link_fills_in_the_visitor_and_the_booking_shows_in_the_chat(): void
    {
        $url = app(ChatBooking::class)->link($this->deployment, $this->chat());
        $this->assertStringStartsWith(url('/book/asha/intro?handoff='), $url);
        $this->assertStringNotContainsString('ravi', $url);

        // The id is used once and taken out of the address.
        $this->get($url)->assertRedirect(url('/book/asha/intro'));
        $this->get('/book/asha/intro?tz=Asia/Kolkata&start='.self::TUESDAY_0900_IST)->assertOk()->assertSee('value="Ravi Kumar"', false)->assertSee('value="ravi@example.test"', false);
        $this->assertNotNull(DB::table('ai_chat_handoffs')->value('used_at'));

        $this->post('/book/asha/intro', ['start' => self::TUESDAY_0900_IST, 'duration' => 60, 'tz' => 'Asia/Kolkata', 'name' => 'Ravi Kumar', 'email' => 'ravi@example.test', 'request_id' => (string) Str::uuid()])
            ->assertRedirect()->assertSessionMissing(ChatBooking::SESSION_KEY);
        $note = DB::table('ai_chat_messages')->where('chat_id', $this->chatId)->where('role', 'system')->value('body');
        $this->assertSame('Intro call booked for Tue 5 Jan, 09:00 (Asia/Kolkata).', $note);

        // A second booking in the same browser is not tied to the chat any more.
        $this->post('/book/asha/intro', ['start' => '2027-01-05T05:30:00Z', 'duration' => 60, 'tz' => 'Asia/Kolkata', 'name' => 'Ravi Kumar', 'email' => 'ravi@example.test', 'request_id' => (string) Str::uuid()])->assertRedirect();
        $this->assertSame(1, DB::table('ai_chat_messages')->where('chat_id', $this->chatId)->where('role', 'system')->count());
    }

    public function test_used_expired_or_foreign_links_fill_in_nothing(): void
    {
        $booking = app(ChatBooking::class);
        $url = $booking->link($this->deployment, $this->chat());
        $this->get($url)->assertRedirect();
        $this->flushSession();
        $this->get($url)->assertRedirect(url('/book/asha/intro'));
        $this->get('/book/asha/intro')->assertOk()->assertDontSee('Ravi Kumar');

        $other = BookingPage::create(['workspace_id' => $this->workspace->id, 'slug' => 'other', 'title' => 'Other']);
        $token = Str::after($booking->link($this->deployment, $this->chat()), 'handoff=');
        $this->get('/book/other?handoff='.$token)->assertRedirect(url('/book/other'));
        $this->get('/book/asha/intro')->assertOk()->assertDontSee('Ravi Kumar');
        $this->assertNull(DB::table('ai_chat_handoffs')->where('token_hash', hash('sha256', $token))->value('used_at'));

        $this->travel(ChatBooking::LINK_MINUTES + 1)->minutes();
        $this->get('/book/asha/intro?handoff='.$token)->assertRedirect();
        $this->get('/book/asha/intro')->assertOk()->assertDontSee('Ravi Kumar');
        $this->assertNotNull($other->id);
    }

    public function test_asking_to_book_shows_the_button_without_the_ai(): void
    {
        Queue::fake();
        $chats = app(WebChats::class);
        $chats->send($this->deployment, $this->chat(), 'Can I book a call with you next week?', (string) Str::uuid());
        Queue::assertNothingPushed();
        $offer = DB::table('ai_chat_messages')->where('chat_id', $this->chatId)->where('action', 'booking')->first();
        $this->assertSame(ChatBooking::OFFER, $offer->body);
        $state = $chats->state($this->deployment, $this->chat(), 0);
        $this->assertTrue($state['booking']);
        $this->assertSame('booking', collect($state['messages'])->last()['action']);

        // Without a live booking page the AI answers as usual and no button is offered.
        DB::table('ai_deployments')->where('id', $this->deployment->id)->update(['booking_page_id' => null]);
        $d = DB::table('ai_deployments')->where('id', $this->deployment->id)->first();
        $chats->send($d, $this->chat(), 'Can I book a call?', (string) Str::uuid());
        Queue::assertPushed(\App\Jobs\AnswerWebChat::class);
        $this->assertFalse($chats->state($d, $this->chat(), 0)['booking']);
    }

    public function test_booking_requests_are_recognised(): void
    {
        foreach (['Can I book a call?', 'I want to schedule a demo', 'I need an appointment', 'When are you free?', 'what is your availability'] as $t) {
            $this->assertTrue(ChatBooking::wantsBooking($t), $t);
        }
        foreach (['Is the book in stock?', 'How long is a call?', 'What do you sell?'] as $t) {
            $this->assertFalse(ChatBooking::wantsBooking($t), $t);
        }
    }

    public function test_the_booking_setting_only_accepts_this_workspaces_pages(): void
    {
        $booking = app(ChatBooking::class);
        $this->assertSame(['booking_page_id' => $this->page->id, 'booking_event_type_id' => null], $booking->parse($this->workspace->id, 'page:'.$this->page->id));
        $elsewhere = $this->workspaceFor($this->user('Bo', 'bo@example.test'), 'Bo Ltd', 5);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $booking->parse($elsewhere->id, 'page:'.$this->page->id);
    }

    public function test_agents_see_each_other_and_can_send_a_booking_link(): void
    {
        $mia = $this->user('Mia Jones', 'mia@example.test');
        DB::table('workspace_memberships')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $mia->id, 'role' => 'editor', 'created_at' => now(), 'updated_at' => now()]);
        $poll = '/ai/inbox/chats/'.$this->chatId.'/poll';
        $this->withoutMiddleware();

        $this->assertNull($this->actingAs($this->owner)->getJson($poll)->json('presence'));
        $this->assertSame('Asha is also here.', $this->actingAs($mia)->getJson($poll.'?typing=1')->json('presence'));
        $this->assertSame('Mia is writing a reply.', $this->actingAs($this->owner)->getJson($poll)->json('presence'));
        $this->travel(10)->seconds();
        $this->actingAs($mia)->getJson($poll);
        $this->assertSame('Mia is also here.', $this->actingAs($this->owner)->getJson($poll)->json('presence'));
        $this->travel(30)->seconds();
        $this->assertNull($this->actingAs($this->owner)->getJson($poll)->json('presence'));

        $this->actingAs($mia)->post('/ai/inbox/chats/'.$this->chatId.'/booking')->assertRedirect();
        $this->assertSame(1, DB::table('ai_chat_messages')->where(['chat_id' => $this->chatId, 'role' => 'agent', 'user_id' => $mia->id, 'action' => 'booking'])->count());
        $this->actingAs($this->owner)->get('/ai/inbox?workspace='.$this->workspace->id.'&chat='.$this->chatId)->assertOk()->assertSee('Send booking link');
    }
}
