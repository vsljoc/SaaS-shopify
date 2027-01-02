<?php

declare(strict_types=1);

namespace App\Services\Shipping;

use App\Models\Shipping\Parcel;
use App\Platform\CourierCatalog;
use App\Models\Shipping\ParcelEvent;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Everything that happened to the parcels of an order. Sellers see it until 60 days after the order was placed. It is
 * deleted after 90: the 30 days between are kept for the platform owner, in case something has to be looked up.
 * Only the log goes; the parcel, its number and its last status stay.
 */
final class ParcelLog
{
    public const SHOWN_DAYS = 60;

    public const KEPT_DAYS = 90;

    public const COURIER = 'courier';
    public const ASKED = 'asked';
    public const MONEY = 'money';
    public const PERSON = 'person';

    public function add(Parcel $parcel, string $kind, string $title, ?string $detail = null, string $level = 'info', ?string $who = null): void
    {
        $this->write($parcel, ['at' => now(), 'kind' => $kind, 'level' => $level, 'title' => $title, 'detail' => $detail, 'who' => $who]);
    }

    /** What the courier saw, each thing once however often we ask. @param list<Carriers\Scan> $scans */
    public function scans(Parcel $parcel, array $scans): int
    {
        $rows = [];
        foreach ($scans as $scan) {
            $mark = sha1($scan->at->getTimestamp().'|'.$scan->title.'|'.$scan->place);
            $rows[$mark] = $this->row($parcel, ['at' => $scan->at, 'kind' => self::COURIER, 'level' => 'info', 'title' => $scan->title, 'detail' => $scan->detail, 'place' => $scan->place, 'mark' => $mark]);
        }

        return $rows === [] ? 0 : ParcelEvent::query()->toBase()->insertOrIgnore(array_values($rows));
    }

    /** All parcels of one order, newest first. @return Collection<int, ParcelEvent> */
    public function ofOrder(string $tenantId, int $orderId, bool $owner = false, int $most = 400): Collection
    {
        return ParcelEvent::query()->with('parcel:id,uid,courier,carrier,awb,reference')
            ->whereIn('parcel_id', Parcel::query()->where(['tenant_id' => $tenantId, 'order_id' => $orderId])->select('id'))
            ->unless($owner, fn ($q) => $q->where('order_placed_at', '>=', now()->subDays(self::SHOWN_DAYS)))
            ->orderByDesc('at')->orderByDesc('id')->limit($most)->get();
    }

    public static function isShown(Parcel $parcel): bool
    {
        return $parcel->order_placed_at->gte(now()->subDays(self::SHOWN_DAYS));
    }

    /** The daily clean-up. */
    public function prune(): int
    {
        $limit = now()->subDays(self::KEPT_DAYS);
        $gone = 0;
        do {
            $ids = ParcelEvent::query()->where('order_placed_at', '<', $limit)->limit(5000)->pluck('id');
            $gone += $ids->isEmpty() ? 0 : ParcelEvent::query()->whereIn('id', $ids)->delete();
        } while ($ids->count() === 5000);
        // Labels name the buyer, so a stored one goes at the same time.
        Parcel::query()->where('order_placed_at', '<', $limit)->whereNotNull('refs')->where('refs', 'like', '%label_file%')->lazyById()->each(function (Parcel $p): void {
            Storage::disk('local')->delete($p->ref('label_file'));
            $p->update(['refs' => array_diff_key($p->refs ?? [], ['label_file' => 1])]);
        });

        return $gone;
    }

    private function write(Parcel $parcel, array $line): void
    {
        // A line that can't be written must never undo the work it is about.
        rescue(fn () => ParcelEvent::query()->toBase()->insert($this->row($parcel, $line)));
    }

    private function row(Parcel $parcel, array $line): array
    {
        $text = static fn (?string $t, int $most): ?string => $t === null || trim($t) === '' ? null : Str::limit(trim(strip_tags($parcel->isOurs() ? CourierCatalog::veil($t) : $t)), $most - 3);

        return ['parcel_id' => $parcel->id, 'order_placed_at' => $parcel->order_placed_at, 'at' => $line['at'], 'kind' => $line['kind'], 'level' => $line['level'], 'title' => $text($line['title'], 160) ?? 'Update',
            'detail' => $text($line['detail'] ?? null, 400), 'place' => $text($line['place'] ?? null, 160), 'who' => $text($line['who'] ?? null, 120), 'mark' => $line['mark'] ?? null];
    }
}
