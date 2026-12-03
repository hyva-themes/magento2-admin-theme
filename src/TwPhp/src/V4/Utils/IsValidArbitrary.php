<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/is-valid-arbitrary.ts`. */
final class IsValidArbitrary
{
    /**
     * Determines if a string might be a valid arbitrary value: no unbalanced parens/brackets and no top-level `;`.
     */
    public static function isValidArbitrary(string $input): bool
    {
        $stack = [];
        $stackPos = 0;
        $len = strlen($input);

        for ($idx = 0; $idx < $len; $idx++) {
            $char = ord($input[$idx]);

            switch ($char) {
                case 0x5c:
                    $idx += 1;
                    break;
                case 0x27:
                case 0x22:
                    while (++$idx < $len) {
                        $next = ord($input[$idx]);
                        if ($next === 0x5c) {
                            $idx += 1;
                            continue;
                        }
                        if ($next === $char) {
                            break;
                        }
                    }
                    break;
                case 0x28:
                    $stack[$stackPos++] = 0x29;
                    break;
                case 0x5b:
                    $stack[$stackPos++] = 0x5d;
                    break;
                case 0x7b:
                    // `{` intentionally does not move the stack pointer
                    break;
                case 0x5d:
                case 0x7d:
                case 0x29:
                    if ($stackPos === 0) {
                        return false;
                    }
                    if ($stackPos > 0 && $char === $stack[$stackPos - 1]) {
                        $stackPos--;
                    }
                    break;
                case 0x3b:
                    if ($stackPos === 0) {
                        return false;
                    }
                    break;
            }
        }

        return true;
    }
}
