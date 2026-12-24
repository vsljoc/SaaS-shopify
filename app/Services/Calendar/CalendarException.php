<?php

declare(strict_types=1);

namespace App\Services\Calendar;

use RuntimeException;

/** A booking request that cannot go ahead; the message is safe to show to the person who made it. */
class CalendarException extends RuntimeException
{
    public function __construct(string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function slotTaken(): self
    {
        return new self('Someone just took this time. Please pick another one.', 409);
    }
}
