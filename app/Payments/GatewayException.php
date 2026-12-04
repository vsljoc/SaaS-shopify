<?php

declare(strict_types=1);

namespace App\Payments;

use RuntimeException;

/** A provider refused or could not be reached; the message is safe to show to the shopper. */
final class GatewayException extends RuntimeException {}
