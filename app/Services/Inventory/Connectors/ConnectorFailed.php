<?php

declare(strict_types=1);

namespace App\Services\Inventory\Connectors;

use RuntimeException;

/** A marketplace did not do what we asked. The message is shown to the seller: no keys, no raw answers. */
final class ConnectorFailed extends RuntimeException
{
    public const KEYS = 'keys';
    public const LATER = 'later';
    public const REFUSED = 'refused';

    private function __construct(public readonly string $why, string $message, public readonly int $retryAfter = 0)
    {
        parent::__construct($message);
    }

    /** The keys are wrong, expired or lack a permission: only the seller can fix it. */
    public static function keys(string $message): self
    {
        return new self(self::KEYS, $message);
    }

    /** Busy or unreachable: try again by ourselves. */
    public static function later(string $message, int $seconds = 0): self
    {
        return new self(self::LATER, $message, $seconds);
    }

    /** It understood the request and said no. */
    public static function refused(string $message): self
    {
        return new self(self::REFUSED, $message);
    }
}
