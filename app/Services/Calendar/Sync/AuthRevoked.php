<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

use RuntimeException;

/** The provider refused our access (withdrawn, expired or the password changed): the host must reconnect. */
class AuthRevoked extends RuntimeException {}
