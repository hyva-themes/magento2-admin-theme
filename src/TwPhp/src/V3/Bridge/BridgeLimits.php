<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

use InvalidArgumentException;

/**
 * Resource limits of the Node side of the Tailwind 3 bridge (JavaScript configs, plugins and content extractors), the
 * counterpart of the limits of the Tailwind 4 bridge. A limit of 0 switches that limit off.
 *
 *  - `timeout`       seconds one request (a callback, the handshake that loads the config) may take (default 30)
 *  - `totalTimeout`  seconds the bridge may spend waiting for Node over its whole life (default 300; idle time between
 *                    requests does not count, so a long-running process is not cut off for being old)
 *  - `maxMessage`    bytes of one message in either direction (default 64 MiB)
 *  - `maxTotal`      bytes Node may send in total (default 512 MiB)
 *  - `maxDepth`      nesting depth of a JSON reply (default 512)
 *
 * When a limit is hit the process is killed, the bridge is closed and a {@see BridgeLimitException} is thrown.
 */
final class BridgeLimits
{
    public const DEFAULT_TIMEOUT = 30.0;
    public const DEFAULT_TOTAL_TIMEOUT = 300.0;
    public const DEFAULT_MAX_MESSAGE = 67108864;
    public const DEFAULT_MAX_TOTAL = 536870912;
    public const DEFAULT_MAX_DEPTH = 512;

    /** @var float */
    public $timeout;
    /** @var float */
    public $totalTimeout;
    /** @var int */
    public $maxMessage;
    /** @var int */
    public $maxTotal;
    /** @var int */
    public $maxDepth;

    /**
     * @param array{timeout?:float|int,totalTimeout?:float|int,maxMessage?:int,maxTotal?:int,maxDepth?:int} $options
     * @throws InvalidArgumentException for unknown options and negative values
     */
    public function __construct(array $options = [])
    {
        $known = ['timeout' => self::DEFAULT_TIMEOUT, 'totalTimeout' => self::DEFAULT_TOTAL_TIMEOUT, 'maxMessage' => self::DEFAULT_MAX_MESSAGE, 'maxTotal' => self::DEFAULT_MAX_TOTAL, 'maxDepth' => self::DEFAULT_MAX_DEPTH];
        foreach ($options as $k => $v) {
            if (!array_key_exists((string) $k, $known)) {
                throw new InvalidArgumentException('Unknown bridge limit "' . substr((string) $k, 0, 64) . '".');
            }
            if (!is_int($v) && !is_float($v) || $v < 0 || is_nan((float) $v)) {
                throw new InvalidArgumentException('Bridge limit "' . $k . '" must be a number of 0 or more.');
            }
            $known[$k] = $v;
        }
        $this->timeout = (float) $known['timeout'];
        $this->totalTimeout = (float) $known['totalTimeout'];
        $this->maxMessage = (int) $known['maxMessage'];
        $this->maxTotal = (int) $known['maxTotal'];
        $this->maxDepth = (int) $known['maxDepth'];
    }

    /** The defaults of a bridge that starts its own Node process. */
    public static function defaults(): self
    {
        return new self();
    }

    /** Size and depth limits only: for a bridge whose peer is a host process we cannot kill (see JsBridge::stdio()). */
    public static function withoutTime(): self
    {
        return new self(['timeout' => 0, 'totalTimeout' => 0]);
    }

    /** @param array<string,float|int> $options */
    public function with(array $options): self
    {
        return new self(array_merge([
            'timeout' => $this->timeout, 'totalTimeout' => $this->totalTimeout, 'maxMessage' => $this->maxMessage,
            'maxTotal' => $this->maxTotal, 'maxDepth' => $this->maxDepth,
        ], $options));
    }
}
