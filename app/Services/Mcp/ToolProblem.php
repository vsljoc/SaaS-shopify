<?php

declare(strict_types=1);

namespace App\Services\Mcp;

use RuntimeException;

/** Something the assistant can act on. Its message is shown as it is, so it never holds anything internal. */
final class ToolProblem extends RuntimeException {}
