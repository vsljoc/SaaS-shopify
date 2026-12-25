<?php

declare(strict_types=1);

namespace App\Services\Calendar\Sync;

use RuntimeException;

/** Any other failure talking to the provider: try again later. The message never holds tokens. */
class ProviderFailed extends RuntimeException {}
