<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Jobs\TellPeople;
use App\Models\Tenant;
use App\Services\ToolSwitches;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Something happened: tell the people it concerns on the phones and computers where they turned notifications on.
 * Call one of site(), account(), people() or platform() where it happens. The work is done by App\Jobs\TellPeople,
 * and nothing that goes wrong here ever stops a sale, a booking or a message.
 */
final class Alerts
{
    /** What people can switch on and off: label, example, and the tool that must be on. All are on until switched off. */
    public const KINDS = [
        'orders' => ['Orders', 'New, paid and cancelled orders, in your stores and on marketplaces', null],
        'customers' => ['Customers and reviews', 'Somebody made an account at your store or wrote a review', null],
        'bookings' => ['Bookings', 'New, moved and cancelled meetings, and hotel requests', null],
        'questions' => ['Questions to your chatbot', 'A visitor starts a chat with your AI assistant', 'ai'],
        'leads' => ['Messages from your websites', 'Somebody filled in a form', 'leads'],
        'parcels' => ['Parcels', 'Delivered, returned or lost', 'parcels'],
        'money' => ['Plan and wallet', 'Trial, renewal, money added, wallet running low', null],
        'sites' => ['Websites and addresses', 'Published, offline, or your own address starts or stops working', null],
        'team' => ['Your team', 'What other people change on your sites, and who joins', null],
        'problems' => ['Things that need you', 'Products running low, a courier, calendar or marketplace that stopped', null],
        'security' => ['Sign-in safety', 'A wrong password or a change to two-step sign-in', null],
        'platform' => ['The platform', 'New customers, trials and sales', null],
    ];

    /** To everybody who can manage this site. The path is one of Studio, never of the store. */
    public static function site(Tenant|string $site, string $kind, string $title, string $body, string $path, string $tag, ?int $except = null): void
    {
        self::queue(['site' => (string) ($site instanceof Tenant ? $site->getKey() : $site)], $kind, $title, $body, $path, $tag, $except);
    }

    /** To everybody who manages this account (stock, chats, calendar), or its owner only. */
    public static function account(string $workspace, string $kind, string $title, string $body, string $path, string $tag, bool $ownerOnly = false, ?int $except = null): void
    {
        self::queue([$ownerOnly ? 'owner' : 'account' => $workspace], $kind, $title, $body, $path, $tag, $except);
    }

    /** @param list<int> $ids */
    public static function people(array $ids, string $kind, string $title, string $body, string $path, string $tag): void
    {
        self::queue(['users' => array_values(array_map('intval', $ids))], $kind, $title, $body, $path, $tag);
    }

    /** To the super admins. */
    public static function platform(string $title, string $body, string $path, string $tag): void
    {
        self::queue(['platform' => true], 'platform', $title, $body, $path, $tag);
    }

    /** The address of a page of Studio without its host: inside a store, url() would name the store. */
    public static function path(string $route, mixed $parameters = []): string
    {
        return route($route, $parameters, false);
    }

    private static function queue(array $to, string $kind, string $title, string $body, string $path, string $tag, ?int $except = null): void
    {
        try {
            $tool = self::KINDS[$kind][2];
            if ($tool !== null && ! app(ToolSwitches::class)->on($tool)) {
                return;
            }
            $job = TellPeople::dispatch($to, $kind, ['title' => mb_substr($title, 0, 120), 'body' => mb_substr(trim($body), 0, 180), 'url' => $path, 'tag' => mb_substr($tag, 0, 100)], $except)->afterCommit();
            // Inside a store the default queue would belong to that store; this one never does.
            if (tenancy()->initialized && config('queue.default') === 'database') {
                $job->onConnection('provisioning');
            }
        } catch (Throwable $e) {
            report($e);
        }
    }

    // ---- What a person wants --------------------------------------------------------------------

    private static function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** @return list<string> kinds this person switched off */
    public static function off(int $userId): array
    {
        $off = json_decode((string) rescue(fn () => self::db()->table('push_choices')->where('user_id', $userId)->value('off')), true);

        return array_values(array_intersect(array_keys(self::KINDS), is_array($off) ? $off : []));
    }

    /** @param list<string> $on */
    public static function choose(int $userId, array $on): void
    {
        self::db()->table('push_choices')->upsert([['user_id' => $userId, 'off' => json_encode(array_values(array_diff(array_keys(self::KINDS), $on))), 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['off', 'updated_at']);
    }

    /** Those of these people who have a browser to tell and did not switch this kind off. @param list<int> $ids @return list<int> */
    public static function listening(array $ids, string $kind): array
    {
        if ($ids === []) {
            return [];
        }
        $ids = self::db()->table('web_push_subscriptions')->whereIn('user_id', $ids)->distinct()->pluck('user_id')->map(intval(...))->all();

        return array_values(array_filter($ids, static fn (int $id): bool => ! in_array($kind, self::off($id), true)));
    }
}
