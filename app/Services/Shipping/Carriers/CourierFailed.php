<?php

declare(strict_types=1);

namespace App\Services\Shipping\Carriers;

use RuntimeException;

/** A courier did not do what we asked. The message is shown to the seller: no keys, no raw answers. */
final class CourierFailed extends RuntimeException
{
    /** The keys are wrong, expired or lack a permission: only the seller can fix it. Nothing was booked. */
    public const KEYS = 'keys';

    /** Busy or unreachable, and nothing was booked: try again by ourselves. */
    public const LATER = 'later';

    /** It understood and said no. Nothing was booked. */
    public const REFUSED = 'refused';

    /** The question was sent and no clear answer came: it may have been done. Look before doing anything again. */
    public const UNSURE = 'unsure';

    private function __construct(public readonly string $why, string $message, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }

    public static function keys(string $message): self
    {
        return new self(self::KEYS, $message);
    }

    public static function later(string $message, int $seconds = 0): self
    {
        return new self(self::LATER, $message, $seconds);
    }

    public static function refused(string $message): self
    {
        return new self(self::REFUSED, $message);
    }

    public static function unsure(string $message): self
    {
        return new self(self::UNSURE, $message);
    }
}
