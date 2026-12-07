<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Rpc;

/** JS -> PHP entry for calling PHP functions that were handed to JavaScript as handles (see {@see Marshal}). */
final class Handles
{
    /**
     * @param list<mixed> $args
     * @return mixed
     */
    public static function call(int $id, array $args = [])
    {
        return Marshal::invoke($id, $args);
    }
}
