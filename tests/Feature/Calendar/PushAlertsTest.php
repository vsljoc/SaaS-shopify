<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Jobs\SendWebPush;
use App\Jobs\TellPeople;
use App\Models\User;
use App\Services\AuditLog;
use App\Services\Calendar\BookingService;
use App\Services\Push\Alerts;
use App\Services\Push\NewNeeds;
use App\Services\Push\WebPush;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** Notifications about everything that happens, to the right people, and only what they want. */
final class PushAlertsTest extends CalendarTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['web_push_subscriptions', 'ai_chat_alert_settings'] as $table) {
            if (! Schema::hasTable($table)) {
                (require database_path('migrations/2027_01_01_000001_add_chat_teams_hours_alerts.php'))->up();
            }
        }
        (require database_path('migrations/2027_01_31_000001_create_push_choices.php'))->up();
        // The list of somebody's sites leaves out the drafts of templates.
        Schema::hasTable('site_templates') || Schema::create('site_templates', function (\Illuminate\Database\Schema\Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('workspace_tenant_id')->nullable();
        });
        Mail::fake();
        Queue::fake([SendWebPush::class]);
    }

    private function listen(User ...$people): void
    {
        foreach ($people as $u) {
            DB::table('web_push_subscriptions')->insert(['user_id' => $u->id, 'endpoint' => 'https://fcm.googleapis.com/fcm/send/'.$u->id, 'endpoint_hash' => hash('sha256', (string) $u->id), 'p256dh' => 'x', 'auth' => 'y', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @return list<array{0: int, 1: string}> */
    private function told(): array
    {
        return Queue::pushed(SendWebPush::class)->map(fn (SendWebPush $j): array => [$j->userId, $j->message['title']])->all();
    }

    public function test_a_booking_rings_for_its_host_with_the_time_and_a_path_of_studio(): void
    {
        $this->listen($this->owner);
        $who = app(BookingService::class)->book($this->eventType(), null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $this->assertSame([[$this->owner->id, 'New booking']], $this->told());
        $message = Queue::pushed(SendWebPush::class)->first()->message;
        $this->assertStringContainsString('Tue 5 Jan, 09:00, Ravi', $message['body']);
        $this->assertSame('/calendar/bookings/'.$who->booking_id, $message['url']);
        // What the host does is no news to the host.
        $this->actingAs($this->owner);
        app(BookingService::class)->reschedule($who->booking, self::ts('2027-01-06T03:30:00Z'), null, $this->owner);
        $this->assertCount(1, $this->told());
    }

    public function test_only_people_with_a_device_who_want_it_are_told(): void
    {
        $root = $this->user('Root', 'root@example.test');
        $root->forceFill(['role' => 'super_admin'])->save();
        $quiet = $this->user('Quiet', 'quiet@example.test');
        $this->listen($this->owner, $root);
        Alerts::people([$this->owner->id, $quiet->id], 'money', 'Paid', 'x', '/wallet', 'a');
        Alerts::platform('New customer', 'x', '/dashboard', 'b');
        Alerts::account($this->workspace->id, 'orders', 'New order', 'x', '/dashboard', 'c');
        Alerts::account($this->workspace->id, 'orders', 'By me', 'x', '/dashboard', 'd', except: $this->owner->id);
        $this->assertSame([[$this->owner->id, 'Paid'], [$root->id, 'New customer'], [$this->owner->id, 'New order']], $this->told());

        $this->actingAs($this->owner)->put('/settings/notifications', ['on' => ['orders']])->assertSessionHasNoErrors();
        $this->assertFalse((bool) DB::table('ai_chat_alert_settings')->where('user_id', $this->owner->id)->value('push'));
        $this->assertNotContains('platform', Alerts::off($this->owner->id));
        Alerts::people([$this->owner->id], 'money', 'Not wanted', 'x', '/wallet', 'a');
        Alerts::people([$this->owner->id], 'orders', 'Wanted', 'x', '/', 'a');
        $this->assertSame([$this->owner->id, 'Wanted'], $this->told()[3]);
        $this->assertCount(4, $this->told());
        $this->put('/settings/notifications', ['on' => ['nonsense']])->assertSessionHasErrors();
    }

    public function test_a_flood_ends_with_one_last_word(): void
    {
        $this->listen($this->owner);
        for ($i = 0; $i < 40; $i++) {
            Alerts::people([$this->owner->id], 'orders', 'Order '.$i, 'x', '/', 'o'.$i);
        }
        $this->assertCount(31, $this->told());
        $this->assertSame('A lot is happening', $this->told()[30][1]);
    }

    public function test_new_things_on_the_home_list_are_told_once(): void
    {
        $this->listen($this->owner);
        $broken = fn () => DB::table('cal_connections')->insert(['workspace_id' => $this->workspace->id, 'user_id' => $this->owner->id, 'provider' => 'google', 'status' => 'needs_reconnect', 'check_busy' => true, 'add_bookings' => true, 'created_at' => now(), 'updated_at' => now()]);
        app(NewNeeds::class)->run();
        $this->assertSame([], $this->told());
        $broken();
        app(NewNeeds::class)->run();
        app(NewNeeds::class)->run();
        $this->assertCount(1, $this->told());
        $this->assertStringContainsString('Google Calendar is disconnected', $this->told()[0][1]);
        // Solved and broken again is news again.
        DB::table('cal_connections')->delete();
        app(NewNeeds::class)->run();
        $broken();
        app(NewNeeds::class)->run();
        $this->assertCount(2, $this->told());
    }

    public function test_a_person_turns_it_on_sends_a_test_and_turns_it_off(): void
    {
        $this->get('/settings')->assertRedirect();
        $this->actingAs($this->owner)->get('/settings')->assertOk()->assertSee('Turn on notifications')->assertSee('Questions to your chatbot')->assertDontSee('New customers, trials and sales');
        $point = openssl_pkey_get_details(openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']))['ec'];
        $keys = ['p256dh' => WebPush::b64("\x04".str_pad($point['x'], 32, "\0", STR_PAD_LEFT).str_pad($point['y'], 32, "\0", STR_PAD_LEFT)), 'auth' => WebPush::b64(random_bytes(16))];
        $this->postJson('/settings/push', ['endpoint' => 'https://evil.example/x', 'keys' => $keys])->assertUnprocessable();
        $this->postJson('/settings/push', ['endpoint' => $at = 'https://fcm.googleapis.com/fcm/send/abc', 'keys' => $keys])->assertOk();
        $this->assertSame(1, DB::table('web_push_subscriptions')->where('user_id', $this->owner->id)->count());
        $this->postJson('/settings/push/test')->assertOk();
        $this->assertSame([[$this->owner->id, 'Notifications work']], $this->told());
        $this->deleteJson('/settings/push', ['endpoint' => $at])->assertOk();
        $this->assertSame(0, DB::table('web_push_subscriptions')->count());
    }

    public function test_a_missing_table_or_a_wrong_password_never_stops_anything(): void
    {
        $this->listen($this->owner);
        app(AuditLog::class)->add('account.sign-in.failed', 'Somebody typed a wrong password for this account', user: $this->owner);
        $this->assertSame([[$this->owner->id, 'Your sign-in']], $this->told());
        Schema::drop('web_push_subscriptions');
        app(BookingService::class)->book($this->eventType(), null, self::ts(self::TUESDAY_0900_IST), 60, $this->person(), (string) Str::uuid());
        $this->assertSame(1, DB::table('cal_bookings')->count());
        $this->assertInstanceOf(TellPeople::class, new TellPeople([], 'orders', []));
    }
}
