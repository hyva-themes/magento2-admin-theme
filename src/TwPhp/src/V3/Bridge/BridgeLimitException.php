<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

/**
 * A {@see BridgeLimits} limit was exceeded: the Node process has been killed and the bridge is closed. Nothing of the
 * offending reply is used.
 */
final class BridgeLimitException extends JsBridgeException
{
    public const TIME = 'timeout';
    public const LIFETIME = 'totalTimeout';
    public const MESSAGE = 'maxMessage';
    public const TOTAL = 'maxTotal';
    public const DEPTH = 'maxDepth';

    /** @var string one of the constants: the name of the {@see BridgeLimits} option that was exceeded */
    private $limit;

    public function __construct(string $limit, string $message)
    {
        parent::__construct($message);
        $this->limit = $limit;
    }

    public function limit(): string
    {
        return $this->limit;
    }
}
