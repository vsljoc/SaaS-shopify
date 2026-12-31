<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use RuntimeException;

/** Why an app cannot be connected by sign-in. $error is the code of the OAuth standard. */
final class SignInProblem extends RuntimeException
{
    /** @param string|null $returnTo address that tells the app; only when that address was checked */
    public function __construct(public readonly string $error, string $message, public readonly ?string $returnTo = null)
    {
        parent::__construct($message);
    }
}
