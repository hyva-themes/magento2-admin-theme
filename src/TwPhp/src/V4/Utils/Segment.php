<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/segment.ts`. */
final class Segment
{
    /**
     * Splits a string on a top-level character (ignoring separators inside parens, brackets, braces and strings).
     *
     * @return list<string>
     */
    public static function segment(string $input, string $separator): array
    {
        $stack = [];
        $stackPos = 0;
        $parts = [];
        $lastPos = 0;
        $len = strlen($input);
        $separatorCode = $separator === '' ? -1 : ord($separator[0]);

        for ($idx = 0; $idx < $len; $idx++) {
            $char = ord($input[$idx]);

            if ($stackPos === 0 && $char === $separatorCode) {
                $parts[] = (string) substr($input, $lastPos, $idx - $lastPos);
                $lastPos = $idx + 1;
                continue;
            }

            switch ($char) {
                case 0x5c: // backslash: the next character is escaped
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
                    $stack[$stackPos++] = 0x7d;
                    break;
                case 0x5d:
                case 0x7d:
                case 0x29:
                    if ($stackPos > 0 && $char === $stack[$stackPos - 1]) {
                        $stackPos--;
                    }
                    break;
            }
        }

        $parts[] = JsString::slice($input, $lastPos);

        return $parts;
    }
}
