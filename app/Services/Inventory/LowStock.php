<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Mail\LowStockMail;
use App\Models\Inventory\Item;
use App\Models\User;
use App\Services\ToolSwitches;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * One email in the morning about products that ran low or sold out since the last one. A product is told once: again
 * only when it gets worse, or when there was enough of it in between. No news, no email.
 */
final class LowStock
{
    private const LISTED = 40;

    public function __construct(private readonly StockBook $book, private readonly ReorderReport $reorder, private readonly ToolSwitches $tools) {}

    /** @return array{on: bool, to: list<int>} */
    public function settings(string $workspaceId): array
    {
        $row = $this->book->db()->table('inv_settings')->where('workspace_id', $workspaceId)->first(['low_mail', 'low_mail_to']);

        return ['on' => (bool) ($row->low_mail ?? false), 'to' => array_map('intval', json_decode((string) ($row->low_mail_to ?? '[]'), true) ?: [])];
    }

    /** @param list<int> $userIds */
    public function save(string $workspaceId, bool $on, array $userIds): void
    {
        $this->book->db()->table('inv_settings')->upsert([[
            'workspace_id' => $workspaceId, 'lead_days' => ReorderReport::LEAD, 'cover_days' => ReorderReport::COVER, 'low_mail' => $on, 'low_mail_to' => json_encode(array_values($userIds)), 'created_at' => now(), 'updated_at' => now(),
        ]], ['workspace_id'], ['low_mail', 'low_mail_to', 'updated_at']);
    }

    /** Who may get it: the people who manage this stock. @return Collection<int, User> */
    public function people(string $workspaceId): Collection
    {
        $db = $this->book->db();

        return User::on($db->getName())->whereNotNull('email_verified_at')->where(fn ($q) => $q
            ->whereIn('id', $db->table('workspace_memberships')->where('workspace_id', $workspaceId)->whereIn('role', ['owner', 'admin'])->select('user_id'))
            ->orWhereIn('id', $db->table('workspaces')->where('id', $workspaceId)->select('owner_id')))->orderBy('name')->orderBy('id')->get(['id', 'name', 'email']);
    }

    /** Everybody who asked for it. @return int emails sent */
    public function run(): int
    {
        if (! $this->tools->on('inventory.alerts')) {
            return 0;
        }

        return (int) $this->book->db()->table('inv_settings')->where('low_mail', true)->orderBy('workspace_id')->pluck('workspace_id')->sum(function (string $id): int {
            try {
                return $this->send($id);
            } catch (\Throwable $e) {
                report($e); // One seller's trouble must not keep the others from their email.

                return 0;
            }
        });
    }

    public function send(string $workspaceId): int
    {
        $people = $this->people($workspaceId)->whereIn('id', $this->settings($workspaceId)['to']);
        if ($people->isEmpty()) {
            return 0;
        }

        return $this->book->db()->transaction(function () use ($workspaceId, $people): int {
            $enough = Item::AVAILABLE_SQL.' > inv_items.low_at';
            $mine = fn () => Item::query()->where('inv_items.workspace_id', $workspaceId);
            $mine()->whereNotNull('low_told')->where(fn ($q) => $q->whereRaw($enough)->orWhereNotNull('archived_at'))->update(['low_told' => null]);
            $low = $mine()->whereNull('archived_at')->whereRaw('not ('.$enough.')')->with('parts')->orderBy('name')->orderBy('id')->get();
            $level = static fn (Item $i): string => $i->available() === 0 ? 'out' : 'low';
            $news = $low->filter(static fn (Item $i): bool => $i->low_told !== $level($i) && $i->low_told !== 'out')->values();
            // Some came in, but still few: when it sells out again, that is news again.
            Item::query()->whereKey($low->filter(static fn (Item $i): bool => $i->low_told === 'out' && $level($i) === 'low')->pluck('id')->all())->update(['low_told' => 'low']);
            if ($news->isEmpty()) {
                return 0;
            }
            $plans = $this->tools->on('inventory.analytics') ? $this->reorder->rows($workspaceId)->keyBy('id') : collect();
            $rows = $news->sortBy(static fn (Item $i): int => $level($i) === 'out' ? 0 : 1)->values()->map(static fn (Item $i): array => [
                'name' => $i->name, 'sku' => $i->sku, 'left' => $i->available(), 'url' => route('inventory.items.show', $i->id),
                'order' => $plans->get($i->id)?->quantity, 'coming' => (int) ($plans->get($i->id)?->coming ?? 0),
            ]);
            foreach ($people as $person) {
                Mail::to($person->email)->queue(new LowStockMail((string) $person->name, (string) $this->book->db()->table('workspaces')->where('id', $workspaceId)->value('name'), $rows->take(self::LISTED)->all(), $rows->count(),
                    $low->count() - $news->count(), route('inventory.stock', ['workspace' => $workspaceId, 'show' => 'low'])));
            }
            foreach ($news->groupBy($level) as $said => $items) {
                Item::query()->whereKey($items->pluck('id')->all())->update(['low_told' => $said]);
            }
            $this->book->db()->table('inv_settings')->where('workspace_id', $workspaceId)->update(['low_mailed_at' => now()]);

            return $people->count();
        });
    }
}
