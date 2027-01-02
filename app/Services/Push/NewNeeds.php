<?php

declare(strict_types=1);

namespace App\Services\Push;

use App\Models\User;
use Modules\Tanent\Services\TenantServiceInterface;
use App\Services\Attention;
use Illuminate\Support\Facades\DB;

/**
 * What App\Services\Attention lists on Home is also sent as a notification, once, when it is new. That covers everything
 * that goes wrong by itself: stock that runs low, a marketplace, courier or calendar that stopped, a refund that failed.
 */
final class NewNeeds
{
    private const PEOPLE = 200;

    /** These are told at the moment they happen. */
    private const TOLD = ['admin.orders.index', 'sites.leads', 'sites.hotels.index', 'calendar.bookings.index', 'ai.inbox.index', 'sites.design'];

    public function __construct(private readonly Attention $attention, private readonly TenantServiceInterface $tenants) {}

    public function run(): int
    {
        $db = DB::connection(config('tenancy.database.central_connection'));
        $sent = 0;
        $people = $db->table('web_push_subscriptions as s')->leftJoin('push_choices as c', 'c.user_id', '=', 's.user_id')->groupBy('s.user_id', 'c.seen_at')
            ->orderByRaw('case when c.seen_at is null then 0 else 1 end')->orderBy('c.seen_at')->limit(self::PEOPLE)->pluck('s.user_id');
        foreach ($people as $id) {
            $sent += (int) rescue(fn () => $this->look($db, (int) $id), 0);
        }

        return $sent;
    }

    private function look(\Illuminate\Database\Connection $db, int $id): int
    {
        $user = User::on($db->getName())->find($id);
        if ($user === null) {
            return 0;
        }
        $row = $db->table('push_choices')->where('user_id', $id)->first();
        $before = json_decode((string) ($row->seen ?? ''), true);
        $now = [];
        foreach ($this->attention->for($user, $this->tenants->listOwned($user), true)['items'] as $item) {
            if ($item['level'] !== 'info' && ! in_array($item['route'], self::TOLD, true)) {
                // "3 products running low" that become 4 are not news.
                $now[substr(sha1($item['route'].json_encode($item['params']).preg_replace('/\d+/', '', $item['text'])), 0, 16)] = $item;
            }
        }
        $db->table('push_choices')->upsert([['user_id' => $id, 'off' => $row->off ?? '[]', 'seen' => json_encode(array_keys($now)), 'seen_at' => now(), 'created_at' => now(), 'updated_at' => now()]], ['user_id'], ['seen', 'seen_at']);
        // The first look only learns what is there: it is on Home already.
        $new = is_array($before) ? array_diff_key($now, array_flip($before)) : [];
        if (count($new) > 3) {
            Alerts::people([$id], 'problems', count($new).' new things need you', implode(', ', array_slice(array_column($new, 'text'), 0, 3)).' and more', Alerts::path('dashboard'), 'needs');
        } else {
            foreach ($new as $key => $item) {
                Alerts::people([$id], 'problems', $item['text'], (string) ($item['detail'] ?? $item['fix']), Alerts::path($item['route'], $item['params']), 'need-'.$key);
            }
        }

        return count($new);
    }
}
