<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

use RuntimeException;

/** The Node side of the Tailwind 3 bridge failed (could not start, closed unexpectedly, sent garbage). */
class JsBridgeException extends RuntimeException
{
}
