<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

/** Port of `utils/to-key-path.ts`. */
final class ToKeyPath
{
    /**
     * Parses a path string into an array of path segments. Square bracket notation `a[b]` "escapes" dots.
     *
     * @return list<string>
     */
    public static function toKeyPath(string $path): array
    {
        $keypath = [];

        foreach (Segment::segment($path, '.') as $part) {
            if (strpos($part, '[') === false) {
                $keypath[] = $part;
                continue;
            }

            $currentIndex = 0;

            while (true) {
                $bracketL = strpos($part, '[', $currentIndex);
                $bracketR = $bracketL === false ? false : strpos($part, ']', $bracketL);

                if ($bracketL === false || $bracketR === false) {
                    break;
                }

                if ($bracketL > $currentIndex) {
                    $keypath[] = (string) substr($part, $currentIndex, $bracketL - $currentIndex);
                }

                $keypath[] = (string) substr($part, $bracketL + 1, $bracketR - $bracketL - 1);
                $currentIndex = $bracketR + 1;
            }

            if ($currentIndex <= strlen($part) - 1) {
                $keypath[] = (string) substr($part, $currentIndex);
            }
        }

        return $keypath;
    }
}
