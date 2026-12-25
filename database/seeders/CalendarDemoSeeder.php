<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Calendar\BookingPage;
use App\Models\Calendar\EventType;
use App\Models\Calendar\Schedule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Local-only calendar demo for the DEV_OWNER account (run DevAccountsSeeder first). It gets its own workspace
 * on its own plan, so no real workspace or plan changes. Safe to run again.
 *
 *   php artisan db:seed --class=CalendarDemoSeeder
 */
class CalendarDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('CalendarDemoSeeder runs only when APP_ENV=local.');
        }
        $email = strtolower(trim((string) env('DEV_OWNER_EMAIL')));
        $owner = $email !== '' ? User::query()->where('email', $email)->first() : null;
        if (! $owner) {
            throw new RuntimeException('Run DevAccountsSeeder first (set DEV_OWNER_EMAIL and DEV_OWNER_PASSWORD in .env).');
        }
        $db = DB::connection(config('tenancy.database.central_connection'));

        $db->transaction(function () use ($db, $owner) {
            $workspace = $db->table('workspaces')->where(['owner_id' => $owner->id, 'name' => 'Calendar demo'])->value('id');
            if (! $workspace) {
                $workspace = (string) Str::uuid();
                $db->table('workspaces')->insert(['id' => $workspace, 'owner_id' => $owner->id, 'name' => 'Calendar demo', 'created_at' => now(), 'updated_at' => now()]);
                $db->table('workspace_memberships')->insert(['workspace_id' => $workspace, 'user_id' => $owner->id, 'role' => 'owner', 'created_at' => now(), 'updated_at' => now()]);
            }
            $plan = $db->table('billing_plans')->where('code', 'local-calendar-demo')->value('id');
            if (! $plan) {
                $plan = (string) Str::uuid();
                $db->table('billing_plans')->insert(['id' => $plan, 'code' => 'local-calendar-demo', 'name' => 'Calendar demo (local)', 'category' => 'dynamic_website', 'version' => 1, 'active' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
            $db->table('billing_plan_features')->updateOrInsert(['plan_id' => $plan, 'feature_key' => 'calendar.event_types'], ['enabled' => true, 'limit_quantity' => 10]);
            $db->table('billing_plan_features')->updateOrInsert(['plan_id' => $plan, 'feature_key' => 'calendar.video'], ['enabled' => true, 'limit_quantity' => null]);
            $db->table('billing_plan_features')->updateOrInsert(['plan_id' => $plan, 'feature_key' => 'calendar.sync'], ['enabled' => true, 'limit_quantity' => null]);
            if (! $db->table('billing_subscriptions')->where(['workspace_id' => $workspace, 'status' => 'active'])->exists()) {
                $db->table('billing_subscriptions')->insert(['id' => (string) Str::uuid(), 'workspace_id' => $workspace, 'plan_id' => $plan, 'status' => 'active',
                    'period_starts_at' => now(), 'period_ends_at' => now()->addYear(), 'created_at' => now(), 'updated_at' => now()]);
            }
            Schedule::query()->firstOrCreate(['workspace_id' => $workspace, 'user_id' => $owner->id, 'is_default' => true],
                ['name' => 'Working hours', 'timezone' => 'Asia/Kolkata', 'weekly' => Schedule::defaultWeekly(), 'overrides' => []]);

            $types = [
                ['slug' => 'intro-call', 'title' => 'Intro call', 'kind' => 'one_on_one', 'durations' => [30, 60], 'location' => 'custom_url', 'location_details' => 'https://meet.example.test/intro', 'description' => 'A short call to understand what you need.'],
                ['slug' => 'strategy-session', 'title' => 'Strategy session', 'kind' => 'one_on_one', 'durations' => [60], 'location' => 'phone', 'requires_approval' => true, 'description' => 'A deeper session. I confirm each request personally.'],
                ['slug' => 'launch-webinar', 'title' => 'Launch webinar', 'kind' => 'group', 'durations' => [60], 'seats' => 25, 'location' => 'custom_url', 'location_details' => 'https://meet.example.test/webinar', 'description' => 'A live walkthrough with Q&A.'],
                ['slug' => 'video-consult', 'title' => 'Video consultation', 'kind' => 'one_on_one', 'durations' => [30], 'location' => 'built_in_video', 'description' => 'Meet on video right here in your browser. Nothing to install.'],
                ['slug' => 'vip-review', 'title' => 'VIP review', 'kind' => 'one_on_one', 'durations' => [45], 'location' => 'custom_url', 'location_details' => 'https://meet.example.test/vip', 'is_hidden' => true],
            ];
            $ids = [];
            foreach ($types as $t) {
                $type = EventType::query()->firstOrCreate(['workspace_id' => $workspace, 'slug' => $t['slug']], $t + ['created_by' => $owner->id, 'min_notice_minutes' => 60]);
                $type->hosts()->syncWithoutDetaching([$owner->id => ['weight' => 1, 'is_active' => true]]);
                $ids[] = $type->id;
            }
            $page = BookingPage::query()->firstOrCreate(['slug' => 'calendar-demo'], ['workspace_id' => $workspace, 'title' => 'Book time with the demo team', 'description' => 'Pick what suits you. Times show in your own time zone.']);
            $page->eventTypes()->syncWithoutDetaching(collect($ids)->mapWithKeys(fn ($id, $i) => [$id => ['position' => $i]])->all());
            $this->command?->info('Calendar demo workspace: '.$workspace.' · page: '.route('book.page', $page->slug));
        });
    }
}
