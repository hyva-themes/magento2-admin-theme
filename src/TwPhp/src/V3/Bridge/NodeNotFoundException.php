<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Bridge;

/** The Node executable is missing or cannot be run, so the bridge could not start. */
final class NodeNotFoundException extends JsBridgeException
{
    /** @var string */
    private $executable;

    /** @var string */
    private $target;

    /**
     * @param string $executable the program that was to be started
     * @param string $target the config file the bridge was started for
     */
    public function __construct(string $executable, string $target, string $message)
    {
        parent::__construct($message);
        $this->executable = $executable;
        $this->target = $target;
    }

    public function executable(): string
    {
        return $this->executable;
    }

    public function target(): string
    {
        return $this->target;
    }
}
