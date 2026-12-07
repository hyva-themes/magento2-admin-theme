<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Bridge;

/** An error thrown by JavaScript code (a plugin, a config callback) running in Node. The message is the JavaScript one. */
final class JsException extends \Exception
{
    /** @var string JavaScript error class name (`TypeError`, ...) */
    public $jsName;

    public function __construct(string $message, string $jsName = 'Error')
    {
        parent::__construct($message);
        $this->jsName = $jsName;
    }
}
