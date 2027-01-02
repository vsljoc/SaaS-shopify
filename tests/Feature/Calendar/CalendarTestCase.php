<?php

declare(strict_types=1);

namespace Tests\Feature\Calendar;

use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Models\User;
use App\View\Composers\AdminShellComposer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Illuminate\Support\ViewErrorBag;
use Tests\Concerns\MakesSites;
use Tests\TestCase;

abstract class CalendarTestCase extends TestCase
{
    use MakesSites;

    protected User $owner;

    protected object $workspace;

    protected Schedule $schedule;

    /** Monday 4 January 2027; Tuesday 09:00 in India is 03:30 UTC. */
    protected const NOW = '2027-01-04 00:00:00';

    protected const TUESDAY_0900_IST = '2027-01-05T03:30:00Z';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'tenancy.database.central_connection' => 'sqlite', 'database.connections.sqlite.database' => ':memory:', 'queue.default' => 'sync']);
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
        (require database_path('migrations/2026_12_07_000001_create_platform_settings_table.php'))->up();
        (require database_path('migrations/2026_11_30_000005_create_billing_foundation.php'))->up();
        (require database_path('migrations/2027_01_13_000001_create_billing_addons.php'))->up();
        (require database_path('migrations/2026_12_24_000001_create_calendar_tables.php'))->up();
        (require database_path('migrations/2026_12_25_000001_add_calendar_video.php'))->up();
        (require database_path('migrations/2026_12_26_000001_add_calendar_reminders_and_feeds.php'))->up();
        (require database_path('migrations/2026_12_27_000001_create_calendar_sync.php'))->up();
        (require database_path('migrations/2026_12_29_000001_create_calendar_insights_api_webhooks.php'))->up();
        (require database_path('migrations/2026_12_30_000001_create_calendar_payments.php'))->up();
        // Chatbots use saved hours and booking pages, and both can show on the owner's sites.
        foreach (['2026_12_22_000001_create_ai_platform_tables', '2026_12_23_000001_create_ai_assistants_and_grants', '2026_12_23_000003_add_ai_playground',
            '2026_12_23_000004_create_ai_deployments', '2026_12_23_000002_create_ai_knowledge', '2026_12_28_000001_create_ai_web_chats', '2027_01_01_000001_add_chat_teams_hours_alerts',
            '2027_01_02_000001_add_chat_booking_and_presence', '2027_01_03_000001_add_chat_cost_control',
            '2027_01_04_000001_add_booking_page_hours_and_sites', '2027_01_04_000002_add_chat_site_and_schedule', '2027_01_05_000001_add_chatbot_settings', '2027_01_06_000001_add_calendar_looks_and_contacts', '2027_01_14_000001_add_chat_to_booking_pages', '2027_01_16_000001_count_video_minutes', '2027_01_26_000001_prepare_one_account_per_user', '2027_01_30_000001_add_google_meet_and_sign_in'] as $m) {
            (require database_path('migrations/'.$m.'.php'))->up();
        }
        $this->createSitesTable();
        Carbon::setTestNow(Carbon::parse(self::NOW, 'UTC'));

        $this->owner = $this->user('Asha', 'asha@example.test');
        $this->workspace = $this->workspaceFor($this->owner, 'Asha Consulting', 5);
        $this->schedule = $this->scheduleFor($this->owner, $this->workspace);

        View::share('errors', new ViewErrorBag);
        $this->app->bind(AdminShellComposer::class, fn () => new class
        {
            public function compose($view): void
            {
                $view->with(['shellUser' => auth()->user(), 'shellSites' => collect()]);
            }
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    protected function user(string $name, string $email): User
    {
        $user = User::create(['name' => $name, 'email' => $email, 'password' => 'password', 'role' => 'customer_owner']);
        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /** A workspace on a plan that allows $limit meeting types (0 = calendar not in the plan). */
    protected function workspaceFor(User $owner, string $name, int $limit): object
    {
        $id = (string) Str::uuid();
        DB::table('workspaces')->insert(['id' => $id, 'owner_id' => $owner->id, 'name' => $name, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('workspace_memberships')->insert(['workspace_id' => $id, 'user_id' => $owner->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
        $plan = (string) Str::uuid();
        DB::table('billing_plans')->insert(['id' => $plan, 'code' => 'cal-'.Str::random(6), 'name' => 'Calendar', 'category' => 'ecommerce', 'version' => 1, 'active' => true, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('billing_plan_features')->insert(['plan_id' => $plan, 'feature_key' => 'calendar.event_types', 'enabled' => $limit > 0, 'limit_quantity' => $limit]);
        DB::table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $id, 'plan_id' => $plan, 'status' => 'active', 'period_starts_at' => now()->subDay(), 'period_ends_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('workspaces')->where('id', $id)->first();
    }

    protected function scheduleFor(User $user, object $workspace, string $tz = 'Asia/Kolkata'): Schedule
    {
        return Schedule::create(['workspace_id' => $workspace->id, 'user_id' => $user->id, 'name' => 'Working hours', 'timezone' => $tz, 'weekly' => Schedule::defaultWeekly(), 'overrides' => [], 'is_default' => true]);
    }

    protected function eventType(array $over = [], ?array $hosts = null, ?object $workspace = null): EventType
    {
        $workspace ??= $this->workspace;
        $type = EventType::create(array_replace([
            'workspace_id' => $workspace->id, 'slug' => 'call-'.Str::lower(Str::random(5)), 'title' => 'Intro call', 'kind' => 'one_on_one',
            'durations' => [60], 'location' => 'custom_url', 'location_details' => 'https://meet.example.test/asha',
            'min_notice_minutes' => 0, 'max_advance_days' => 60, 'created_by' => $this->owner->id,
        ], $over));
        foreach ($hosts ?? [$this->owner] as $host) {
            $type->hosts()->attach($host->id, ['weight' => 1, 'is_active' => true]);
        }

        return $type;
    }

    protected function person(string $email = 'ravi@example.test', string $name = 'Ravi'): array
    {
        return ['name' => $name, 'email' => $email, 'phone' => null, 'timezone' => 'America/New_York', 'answers' => []];
    }

    protected static function ts(string $iso): int
    {
        return Carbon::parse($iso)->getTimestamp();
    }
}
