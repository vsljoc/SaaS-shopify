<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

use RuntimeException;

/** The provider no longer knows our "changes since" token: load everything again. */
class SyncTokenExpired extends RuntimeException {}
