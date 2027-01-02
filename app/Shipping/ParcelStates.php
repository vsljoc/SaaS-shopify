<?php

declare(strict_types=1);

namespace App\Shipping;

/** Where a parcel can be. Every courier's own words are turned into these; its words are kept next to them. */
final class ParcelStates
{
    public const QUEUED = 'queued';
    public const BOOKING = 'booking';

    /** We asked and no clear answer came: it may be booked. Nothing is booked again or paid back before that is known. */
    public const CHECKING = 'checking';
    public const BOOKED = 'booked';
    public const PICKED_UP = 'picked_up';
    public const IN_TRANSIT = 'in_transit';
    public const OUT = 'out_for_delivery';
    public const UNDELIVERED = 'undelivered';
    public const DELIVERED = 'delivered';
    public const RETURNING = 'returning';
    public const RETURNED = 'returned';
    public const LOST = 'lost';
    public const CANCELLED = 'cancelled';
    public const FAILED = 'failed';

    /** state => [words, badge colour] */
    public const LIST = [
        self::QUEUED => ['Waiting to be booked', 'info'], self::BOOKING => ['Being booked', 'info'], self::CHECKING => ['Needs checking', 'warn'],
        self::BOOKED => ['Booked', 'info'], self::PICKED_UP => ['Picked up', 'info'], self::IN_TRANSIT => ['On the way', 'info'], self::OUT => ['Out for delivery', 'info'],
        self::UNDELIVERED => ['Not delivered yet', 'warn'], self::DELIVERED => ['Delivered', 'ok'], self::RETURNING => ['Coming back', 'warn'], self::RETURNED => ['Returned to you', 'bad'],
        self::LOST => ['Lost or damaged', 'bad'], self::CANCELLED => ['Cancelled', ''], self::FAILED => ['Not booked', 'bad'],
    ];

    public const CLOSED = [self::DELIVERED, self::RETURNED, self::LOST, self::CANCELLED, self::FAILED];

    public const BEFORE_PICKUP = [self::QUEUED, self::BOOKED];

    /** Followed by asking the courier. */
    public const MOVING = [self::BOOKED, self::PICKED_UP, self::IN_TRANSIT, self::OUT, self::UNDELIVERED, self::RETURNING];

    /** The groups a seller filters by. */
    public const GROUPS = [
        'attention' => ['Needs you', [self::CHECKING, self::UNDELIVERED]],
        'pickup' => ['To be picked up', [self::QUEUED, self::BOOKING, self::BOOKED]],
        'moving' => ['On the way', [self::PICKED_UP, self::IN_TRANSIT, self::OUT]],
        'delivered' => ['Delivered', [self::DELIVERED]],
        'back' => ['Back or lost', [self::RETURNING, self::RETURNED, self::LOST]],
        'cancelled' => ['Cancelled', [self::CANCELLED]],
        'failed' => ['Not booked', [self::FAILED]],
    ];

    public static function label(string $state): string
    {
        return self::LIST[$state][0] ?? $state;
    }

    public static function colour(string $state): string
    {
        return self::LIST[$state][1] ?? '';
    }

    /** Minutes until the courier is asked again by itself. */
    public static function every(string $state): int
    {
        return match ($state) {
            self::OUT => 30, self::BOOKED, self::UNDELIVERED => 120, self::PICKED_UP, self::IN_TRANSIT => 180, default => 360,
        };
    }
}
