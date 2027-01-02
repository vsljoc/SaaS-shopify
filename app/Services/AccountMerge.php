<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\User;
use App\Services\Ai\AiPlans;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Brings the workspaces a person got before (one for every site) together in their one account.
 *
 * Nothing is deleted except a team member's way into the account (see members()). Every value that changes is written
 * down first, so undo() can put it back. Plans, invoices and payments stay where they are: App\Services\Billing\PlanLimits
 * counts all workspaces of a person. The emptied workspace stays too and points to the account (workspaces.merged_into),
 * so old links, feeds and payment notices still find their way.
 */
final class AccountMerge
{
    /** Tables whose rows simply change their workspace. Those with special cases are handled first. */
    private const MOVES = [
        'tenants', 'workspace_invitations',
        'ai_assistants', 'ai_knowledge_sources', 'ai_deployments', 'ai_chats', 'ai_chat_teams',
        'cal_schedules', 'cal_event_types', 'cal_booking_pages', 'cal_bookings', 'cal_booking_payments', 'cal_page_views', 'cal_webhook_endpoints',
        'cal_outgoing_events', 'cal_api_keys', 'cal_video_usage',
        'inv_places', 'inv_suppliers', 'inv_items', 'inv_channels', 'inv_listings', 'inv_movements', 'inv_orders', 'inv_order_lines', 'inv_purchases', 'inv_price_changes',
    ];

    /** Only one for each of these in an account. When the account has one already, the other stays behind: what it is used for still works. */
    private const ONE_OF = [
        'cal_holidays' => ['user_id', 'day'], 'cal_contacts' => ['email'], 'cal_calendar_feeds' => ['user_id'],
        'workspace_domains' => ['domain'],
        'cal_connections' => ['user_id', 'provider'], 'cal_payment_accounts' => [], 'inv_settings' => [],
    ];

    /** Something in one of these belongs to the whole account: calendar, chats or stock. */
    private const SHARED = ['ai_assistants', 'ai_chats', 'cal_event_types', 'cal_booking_pages', 'cal_bookings', 'cal_contacts', 'inv_items', 'inv_channels'];

    private int $merge = 0;

    /** @var list<string> */
    private array $notes = [];

    public function __construct(private readonly Accounts $accounts, private readonly AiPlans $plans) {}

    private function db(): Connection
    {
        return DB::connection(config('tenancy.database.central_connection'));
    }

    /** Workspaces of this person that are not in the account yet. @return list<string> */
    public function waiting(int $userId): array
    {
        $account = $this->accounts->find($userId)?->id ?? $this->accounts->choose($userId)?->id;

        return $this->accounts->owned($userId)->pluck('id')->reject(static fn (string $id): bool => $id === $account)->values()->all();
    }

    /**
     * Moves everything of one person, all or nothing. With $really = false the same is done and taken back at once, so
     * the trial shows what would really happen.
     *
     * @return array{merged: int, notes: list<string>, counts: array<string, int>}
     */
    public function run(User $user, bool $really): array
    {
        $this->notes = [];
        $db = $this->db();
        $db->beginTransaction();
        try {
            $userId = (int) $user->getKey();
            $db->table('users')->where('id', $userId)->lockForUpdate()->firstOrFail();
            $account = (string) $this->accounts->of($user)->id;
            $from = $this->waiting($userId);
            $all = [$account, ...$from];
            $db->table('workspaces')->whereIn('id', $all)->orderBy('id')->lockForUpdate()->get();
            $before = $this->totals($all);
            $ids = [];
            foreach ($from as $workspace) {
                $ids[$workspace] = (int) $db->table('account_merges')->insertGetId(['user_id' => $userId, 'from_workspace' => $workspace, 'into_workspace' => $account, 'created_at' => now(), 'updated_at' => now()]);
            }
            if ($from !== []) {
                // Before anything moves, so it can be seen whose things were where.
                $this->merge = reset($ids);
                $this->members($userId, $account, $all);
            }
            foreach ($from as $workspace) {
                $this->merge = $ids[$workspace];
                $this->join($userId, $workspace, $account);
            }
            $after = $this->totals($all);
            if ($before !== $after) {
                throw new RuntimeException('The totals before and after differ, so nothing was changed: '.json_encode(array_diff_assoc($after, $before)).' instead of '.json_encode(array_diff_assoc($before, $after)).'.');
            }
            $left = $this->left($from);
            if ($left !== []) {
                throw new RuntimeException('Something was left behind, so nothing was changed: '.json_encode($left).'.');
            }
            if ($ids !== []) {
                $db->table('account_merges')->whereIn('id', $ids)->update(['notes' => json_encode($this->notes, JSON_UNESCAPED_UNICODE)]);
            }
            $really ? $db->commit() : $db->rollBack();
        } catch (\Throwable $e) {
            $db->rollBack();
            throw $e;
        }
        if ($really && $from !== []) {
            // Which assistants are on follows all plans together now.
            $this->plans->sync($account);
        }

        return ['merged' => count($from), 'notes' => $this->notes, 'counts' => $before];
    }

    /** Takes the last move of this person back. What was made since then stays in the account. */
    public function undo(User $user): int
    {
        return $this->db()->transaction(function () use ($user): int {
            $db = $this->db();
            $db->table('users')->where('id', $user->getKey())->lockForUpdate()->firstOrFail();
            $merges = $db->table('account_merges')->where('user_id', $user->getKey())->whereNull('undone_at')->orderByDesc('id')->get();
            foreach ($merges as $merge) {
                foreach ($db->table('account_merge_rows')->where('merge_id', $merge->id)->orderByDesc('id')->lazy(500) as $row) {
                    if ($row->column_name === '-') {
                        $db->table($row->table_name)->where($row->key_column, $row->row_key)->delete();

                        continue;
                    }
                    if ($row->column_name === '*') {
                        $db->table($row->table_name)->insertOrIgnore((array) json_decode((string) $row->old_value, true));

                        continue;
                    }
                    // For a key that was changed itself, the row is found under its new value.
                    $key = $row->key_column === $row->column_name ? $row->new_value : $row->row_key;
                    $db->table($row->table_name)->where($row->key_column, $key)
                        ->where($row->column_name, $row->new_value)->update([$row->column_name => $row->old_value]);
                }
                $db->table('cal_old_links')->whereIn('event_type_id', $db->table('cal_event_types')->where('workspace_id', $merge->from_workspace)->select('id'))->delete();
                $this->balance($merge->from_workspace);
                $this->balance($merge->into_workspace);
                $db->table('account_merges')->where('id', $merge->id)->update(['undone_at' => now(), 'updated_at' => now()]);
            }

            return $merges->count();
        });
    }

    // ---- One workspace ------------------------------------------------------------------------

    private function join(int $owner, string $from, string $into): void
    {
        $db = $this->db();
        $name = (string) $db->table('workspaces')->where('id', $from)->value('name');
        $this->plan($from, $into, $name);
        $this->credits($from, $into);
        $this->hours($from, $into);
        $this->payments($from, $into, $name);
        $this->contacts($from, $into);
        $this->links($from, $into, $name);
        $this->stock($from, $into, $name);
        foreach ($db->table('ai_chat_teams')->where('workspace_id', $from)->whereIn('name', $db->table('ai_chat_teams')->where('workspace_id', $into)->select('name'))->get(['id', 'name']) as $team) {
            $this->change('ai_chat_teams', 'id', $team->id, 'name', $team->name, $this->free('ai_chat_teams', 'name', [$from, $into], $team->name, ' '));
        }
        foreach (self::ONE_OF as $table => $columns) {
            $this->moveOneOf($table, $columns, $from, $into);
        }
        foreach (self::MOVES as $table) {
            $this->move($table, $from, $into);
        }
        $this->change('workspaces', 'id', $from, 'merged_into', null, $into);
    }

    /** The account gets the running plan when it has none. Of several plans only the account's own goes on. */
    private function plan(string $from, string $into, string $name): void
    {
        $live = fn (string $id) => $this->db()->table('billing_subscriptions')->where('workspace_id', $id)->whereIn('status', ['trialing', 'active', 'past_due'])->first();
        $sub = $live($from);
        if ($sub === null) {
            return;
        }
        $old = $live($into);
        if ($old !== null && now()->gte($old->period_ends_at)) {
            // Over already, only not written down yet.
            $this->change('billing_subscriptions', 'id', $old->id, 'status', $old->status, 'expired');
            $old = null;
        }
        if ($old === null) {
            $this->change('billing_subscriptions', 'id', $sub->id, 'workspace_id', $from, $into);
            foreach ($this->db()->table('billing_workspace_addons')->where('workspace_id', $from)->pluck('id') as $id) {
                $this->change('billing_workspace_addons', 'id', $id, 'workspace_id', $from, $into);
            }

            return;
        }
        if ($sub->auto_renew) {
            $this->change('billing_subscriptions', 'id', $sub->id, 'auto_renew', true, false);
        }
        $this->notes[] = 'The plan of “'.$name.'” counts until '.substr((string) $sub->period_ends_at, 0, 10).' and does not renew.';
    }

    /** All credits go along, with the day they expire. */
    private function credits(string $from, string $into): void
    {
        $db = $this->db();
        $old = $db->table('ai_accounts')->where('workspace_id', $from)->lockForUpdate()->first();
        if ($old === null) {
            return;
        }
        $new = $db->table('ai_accounts')->where('workspace_id', $into)->lockForUpdate()->first();
        if ($new === null) {
            $this->change('ai_accounts', 'id', $old->id, 'workspace_id', $from, $into);

            return;
        }
        $mine = $db->table('billing_subscriptions')->where('workspace_id', $from)->whereIn('status', ['active', 'trialing'])->exists();
        foreach ($db->table('ai_credit_grants')->where('account_id', $old->id)->orderBy('id')->get(['id', 'source']) as $grant) {
            // The plan that stayed behind goes on giving its monthly credits under this name (AiPlans::sync).
            if (($mine && str_starts_with((string) $grant->source, 'cycle:')) || $db->table('ai_credit_grants')->where(['account_id' => $new->id, 'source' => $grant->source])->exists()) {
                $this->change('ai_credit_grants', 'id', $grant->id, 'source', $grant->source, $grant->source.AiPlans::mark($from));
            }
            $this->change('ai_credit_grants', 'id', $grant->id, 'account_id', $old->id, $new->id);
        }
        $this->record('ai_requests', 'id', 'account_id', $old->id, $new->id, $db->table('ai_requests')->where('account_id', $old->id));
        $this->record('ai_ledger', 'id', 'account_id', $old->id, $new->id, $db->table('ai_ledger')->where('account_id', $old->id));
        $this->balance($from);
        $this->balance($into);
    }

    /** What an account has is what its grants have left. */
    private function balance(string $workspace): void
    {
        $account = $this->db()->table('ai_accounts')->where('workspace_id', $workspace)->value('id');
        if ($account !== null) {
            $sum = $this->db()->table('ai_credit_grants')->where('account_id', $account)->selectRaw('coalesce(sum(remaining), 0) as balance, coalesce(sum(reserved), 0) as reserved')->first();
            $this->db()->table('ai_accounts')->where('id', $account)->update(['balance' => $sum->balance, 'reserved' => $sum->reserved, 'updated_at' => now()]);
        }
    }

    /** A person has one set of usual hours. Meeting types that used the other ones now name them. */
    private function hours(string $from, string $into): void
    {
        $db = $this->db();
        $usual = $db->table('cal_schedules')->where(['workspace_id' => $from, 'is_default' => true])
            ->whereIn('user_id', $db->table('cal_schedules')->where(['workspace_id' => $into, 'is_default' => true])->select('user_id'))->get(['id', 'user_id']);
        foreach ($usual as $schedule) {
            $types = $db->table('cal_event_types as t')->join('cal_event_type_hosts as h', 'h.event_type_id', '=', 't.id')->where('t.workspace_id', $from)->whereNull('t.schedule_id')
                ->where('h.user_id', $schedule->user_id)->where('t.kind', '<>', 'round_robin')->pluck('t.id');
            foreach ($types as $id) {
                $this->change('cal_event_types', 'id', $id, 'schedule_id', null, $schedule->id);
            }
            $this->change('cal_schedules', 'id', $schedule->id, 'is_default', true, false);
        }
    }

    /** Money for a meeting goes where it always went. */
    private function payments(string $from, string $into, string $name): void
    {
        $db = $this->db();
        $theirs = $db->table('cal_payment_accounts')->where('workspace_id', $from)->value('id');
        if ($theirs === null || ! $db->table('cal_payment_accounts')->where('workspace_id', $into)->exists()) {
            return;
        }
        foreach ($db->table('cal_event_types')->where('workspace_id', $from)->whereNull('payment_account_id')->pluck('id') as $id) {
            $this->change('cal_event_types', 'id', $id, 'payment_account_id', null, $theirs);
        }
        $this->notes[] = 'Meetings of “'.$name.'” are still paid into the payment account that was connected there.';
    }

    /** The same email address is one contact: what was written about them is kept together. */
    private function contacts(string $from, string $into): void
    {
        $db = $this->db();
        $twice = $db->table('cal_contacts as a')->join('cal_contacts as b', fn ($j) => $j->on('a.email', '=', 'b.email')->where('b.workspace_id', $into))
            ->where('a.workspace_id', $from)->get(['a.id as old', 'a.notes as old_notes', 'a.phone as old_phone', 'b.id as new', 'b.notes as new_notes', 'b.phone as new_phone']);
        foreach ($twice as $c) {
            if ((string) $c->old_notes !== '' && $c->old_notes !== $c->new_notes) {
                $this->change('cal_contacts', 'id', $c->new, 'notes', $c->new_notes, trim($c->new_notes."\n\n".$c->old_notes));
            }
            if ((string) $c->new_phone === '' && (string) $c->old_phone !== '') {
                $this->change('cal_contacts', 'id', $c->new, 'phone', $c->new_phone, $c->old_phone);
            }
            $this->record('cal_booking_attendees', 'id', 'contact_id', $c->old, $c->new, $db->table('cal_booking_attendees')->where('contact_id', $c->old));
        }
    }

    /** Two meeting types with the same address: one gets a new one, and its old address keeps working. */
    private function links(string $from, string $into, string $name): void
    {
        $db = $this->db();
        $pages = $db->table('cal_booking_pages')->where('workspace_id', $from)->pluck('id');
        foreach ($db->table('cal_event_types')->where('workspace_id', $from)->whereIn('slug', $db->table('cal_event_types')->where('workspace_id', $into)->select('slug'))->orderBy('id')->get(['id', 'slug', 'title']) as $type) {
            $slug = $this->free('cal_event_types', 'slug', [$from, $into], $type->slug, '-');
            $this->change('cal_event_types', 'id', $type->id, 'slug', $type->slug, $slug);
            foreach ($pages as $page) {
                $db->table('cal_old_links')->insertOrIgnore(['booking_page_id' => $page, 'slug' => $type->slug, 'event_type_id' => $type->id]);
            }
            $this->notes[] = '“'.$type->title.'” of “'.$name.'” now ends with /'.$slug.'. Its old address still works.';
        }
    }

    /** Counted pieces never change: two products with the same SKU stay two products. */
    private function stock(string $from, string $into, string $name): void
    {
        $db = $this->db();
        $skus = $db->table('inv_items')->where('workspace_id', $from)->whereIn('sku', $db->table('inv_items')->where('workspace_id', $into)->select('sku'))->orderBy('id')->get(['id', 'sku']);
        foreach ($skus as $item) {
            $this->change('inv_items', 'id', $item->id, 'sku', $item->sku, $this->free('inv_items', 'sku', [$from, $into], $item->sku, '-'));
        }
        if ($skus->isNotEmpty()) {
            $this->notes[] = $skus->count().' '.($skus->count() === 1 ? 'product' : 'products').' of “'.$name.'” had an SKU that was used already and got a new one. Look whether they are the same product.';
        }
        $this->places($from, $into, $name);
        $seq = (int) $db->table('inv_purchases')->whereIn('workspace_id', [$from, $into])->max('seq');
        foreach ($db->table('inv_purchases')->where('workspace_id', $from)->whereIn('seq', $db->table('inv_purchases')->where('workspace_id', $into)->select('seq'))->orderBy('seq')->get(['id', 'seq']) as $order) {
            $this->change('inv_purchases', 'id', $order->id, 'seq', $order->seq, ++$seq);
        }
    }

    /**
     * Pieces that are not written down at another place are at the main place. Two main places become one, so the pieces
     * at the main place of the joining workspace are written down there before it stops being one.
     */
    private function places(string $from, string $into, string $name): void
    {
        $db = $this->db();
        $main = fn (string $id) => $db->table('inv_places')->where(['workspace_id' => $id, 'is_main' => true])->whereNull('removed_at')->value('id');
        $old = $main($from);
        $new = $main($into);
        if ($old === null && $new === null) {
            return;
        }
        $items = fn (string $id) => $db->table('inv_items')->where('workspace_id', $id);
        if ($old !== null && $new === null && ! $items($into)->exists()) {
            return; // Its places are the places of the account.
        }
        $now = ['created_at' => now(), 'updated_at' => now()];
        if ($new === null) {
            $new = $db->table('inv_places')->insertGetId(['workspace_id' => $into, 'name' => 'Main place', 'is_main' => true] + $now);
        }
        if ($old === null) {
            if (! $items($from)->exists()) {
                return;
            }
            $old = $db->table('inv_places')->insertGetId(['workspace_id' => $from, 'name' => mb_substr($name, 0, 80), 'is_main' => true] + $now);
        }
        $rest = 'i.on_hand - coalesce((select sum(s.on_hand) from inv_place_stock s where s.item_id = i.id), 0)';
        $db->table('inv_place_stock')->insertUsing(['item_id', 'place_id', 'on_hand'], $db->table('inv_items as i')->where('i.workspace_id', $from)->where('i.is_bundle', false)
            ->whereRaw($rest.' <> 0')->selectRaw('i.id, '.(int) $old.', '.$rest));
        // At a main place they are not written down, so undoing takes them off again.
        $this->note('inv_place_stock', 'place_id', $old, '-', null, null);
        $this->change('inv_places', 'id', $old, 'is_main', true, false);
    }

    // ---- Who may come in ------------------------------------------------------------------------

    /**
     * Nobody sees more than before: who is in the account afterwards was in every workspace that had a calendar, chats or
     * stock. The others keep their sites, and the owner can let them in on the Team page.
     *
     * @param  list<string>  $all
     */
    private function members(int $owner, string $account, array $all): void
    {
        $db = $this->db();
        $used = array_values(array_filter($all, fn (string $id): bool => $this->shared($id))) ?: $all;
        $rows = $db->table('workspace_memberships')->whereIn('workspace_id', $all)->where('user_id', '<>', $owner)->get();
        foreach ($rows->groupBy('user_id') as $userId => $theirs) {
            $in = $theirs->keyBy('workspace_id');
            $everywhere = collect($used)->every(static fn (string $id): bool => $in->has($id));
            $role = $everywhere && collect($used)->every(static fn (string $id): bool => in_array($in[$id]->role, ['owner', 'admin'], true)) ? 'admin' : 'staff';
            $here = $in->get($account);
            if ($everywhere && $here === null) {
                $id = $db->table('workspace_memberships')->insertGetId(['workspace_id' => $account, 'user_id' => $userId, 'role' => $role, 'created_at' => now(), 'updated_at' => now()]);
                $this->note('workspace_memberships', 'id', $id, '-', null, null);
            } elseif ($everywhere && $here->role !== $role) {
                $this->change('workspace_memberships', 'id', $here->id, 'role', $here->role, $role);
            } elseif (! $everywhere) {
                if ($here !== null) {
                    $this->note('workspace_memberships', 'id', $here->id, '*', json_encode($here), null);
                    $db->table('workspace_memberships')->where('id', $here->id)->delete();
                }
                $this->notes[] = $db->table('users')->where('id', $userId)->value('name').' keeps their sites. Calendar, chats and stock are closed for them until the owner opens them on the Team page.';
            }
        }
    }

    private function shared(string $workspace): bool
    {
        foreach (self::SHARED as $table) {
            if ($this->db()->table($table)->where('workspace_id', $workspace)->exists()) {
                return true;
            }
        }

        return false;
    }

    // ---- Moving and writing down ------------------------------------------------------------------

    private function move(string $table, string $from, string $into): void
    {
        $this->record($table, 'id', 'workspace_id', $from, $into, $this->db()->table($table)->where('workspace_id', $from));
    }

    /** @param list<string> $columns */
    private function moveOneOf(string $table, array $columns, string $from, string $into): void
    {
        $there = $this->db()->table($table.' as there')->where('there.workspace_id', $into);
        foreach ($columns as $column) {
            $there->whereColumn('there.'.$column, $table.'.'.$column);
        }
        $this->record($table, $table === 'inv_settings' ? 'workspace_id' : 'id', 'workspace_id', $from, $into, $this->db()->table($table)->where('workspace_id', $from)->whereNotExists($there->selectRaw('1')));
    }

    /** Writes down which rows a query finds, then gives their column the new value. */
    private function record(string $table, string $key, string $column, mixed $old, mixed $new, \Illuminate\Database\Query\Builder $rows): void
    {
        $this->db()->table('account_merge_rows')->insertUsing(['merge_id', 'table_name', 'key_column', 'row_key', 'column_name', 'old_value', 'new_value'],
            (clone $rows)->selectRaw($this->merge.', ?, ?, cast('.$key.' as varchar(64)), ?, ?, ?', [$table, $key, $column, (string) $old, (string) $new]));
        $rows->update([$column => $new]);
    }

    private function change(string $table, string $key, int|string $id, string $column, mixed $old, mixed $new): void
    {
        $this->note($table, $key, $id, $column, $old, $new);
        $this->db()->table($table)->where($key, $id)->update([$column => $new]);
    }

    private function note(string $table, string $key, int|string $id, string $column, mixed $old, mixed $new): void
    {
        $text = static fn (mixed $v): ?string => is_bool($v) ? ($v ? '1' : '0') : ($v === null ? null : (string) $v);
        $this->db()->table('account_merge_rows')->insert(['merge_id' => $this->merge, 'table_name' => $table, 'key_column' => $key, 'row_key' => (string) $id, 'column_name' => $column, 'old_value' => $text($old), 'new_value' => $text($new)]);
    }

    /** @param list<string> $workspaces */
    private function free(string $table, string $column, array $workspaces, string $taken, string $join): string
    {
        for ($n = 2; ; $n++) {
            $try = mb_substr($taken, 0, 50).$join.$n;
            if (! $this->db()->table($table)->whereIn('workspace_id', $workspaces)->where($column, $try)->exists()) {
                return $try;
            }
        }
    }

    // ---- Checking ---------------------------------------------------------------------------------

    /** What must be the same before and after. @param list<string> $workspaces @return array<string, int> */
    private function totals(array $workspaces): array
    {
        $db = $this->db();
        $totals = [];
        foreach ([...self::MOVES, ...array_keys(self::ONE_OF), 'billing_subscriptions', 'billing_invoices', 'billing_workspace_addons'] as $table) {
            if ($table !== 'inv_places') {
                $totals[$table] = $db->table($table)->whereIn('workspace_id', $workspaces)->count();
            }
        }
        $accounts = $db->table('ai_accounts')->whereIn('workspace_id', $workspaces)->pluck('id');
        $totals['credits'] = (int) $db->table('ai_accounts')->whereIn('id', $accounts)->sum('balance');
        $totals['credits_held'] = (int) $db->table('ai_accounts')->whereIn('id', $accounts)->sum('reserved');
        $totals['credit_grants'] = $db->table('ai_credit_grants')->whereIn('account_id', $accounts)->count();
        $totals['ai_requests'] = $db->table('ai_requests')->whereIn('account_id', $accounts)->count();
        $totals['pieces'] = (int) $db->table('inv_items')->whereIn('workspace_id', $workspaces)->sum('on_hand');
        $totals['attendees'] = $db->table('cal_booking_attendees')->whereIn('booking_id', $db->table('cal_bookings')->whereIn('workspace_id', $workspaces)->select('id'))->whereNotNull('contact_id')->count();

        return $totals;
    }

    /** @param list<string> $workspaces @return array<string, int> */
    private function left(array $workspaces): array
    {
        $left = [];
        foreach (self::MOVES as $table) {
            if (($many = $this->db()->table($table)->whereIn('workspace_id', $workspaces)->count()) > 0) {
                $left[$table] = $many;
            }
        }

        return $left;
    }
}
