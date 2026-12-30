<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Too many AI requests at this moment. Unlike a spent budget, trying again in a few seconds helps. */
final class ChatBusy extends HttpException
{
    public function __construct()
    {
        parent::__construct(429);
    }
}
