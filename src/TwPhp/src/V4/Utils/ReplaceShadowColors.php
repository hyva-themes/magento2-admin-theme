<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

use Hyva\TwPhp\V4\ValueParser;

/** Port of `utils/replace-shadow-colors.ts`. */
final class ReplaceShadowColors
{
    private const KEYWORDS = ['inset' => true, 'inherit' => true, 'initial' => true, 'revert' => true, 'unset' => true];
    private const LENGTH_FUNCTIONS = ['calc' => true, 'clamp' => true, 'max' => true, 'min' => true, '--spacing' => true];
    private const COLOR_FUNCTIONS = [
        'color' => true, 'color-mix' => true, 'contrast-color' => true, 'device-cmyk' => true, 'hsl' => true,
        'hsla' => true, 'hwb' => true, 'lab' => true, 'lch' => true, 'light-dark' => true, 'oklab' => true,
        'oklch' => true, 'rgb' => true, 'rgba' => true, '--alpha' => true,
    ];

    /**
     * @param callable(string):string $replacement
     */
    public static function replaceShadowColors(string $input, callable $replacement): string
    {
        // The TS code walks the top level of each shadow only (functions are skipped), so plain loops are enough.
        $replaceAt = static function (array &$ast, int $idx) use ($replacement): void {
            $color = ValueParser::toCss([$ast[$idx]]);
            array_splice($ast, $idx, 1, ValueParser::parse($replacement($color)));
        };

        $shadows = [];
        foreach (Segment::segment($input, ',') as $shadow) {
            $shadow = JsString::trim($shadow);
            $ast = ValueParser::parse($shadow);

            $unknown = null;
            $unknowns = 0;
            $lengths = 0;
            $replaced = false;

            foreach ($ast as $idx => $node) {
                if ($node['kind'] === 'word') {
                    $lower = strtolower($node['value']);

                    // Skip known keywords
                    if (isset(self::KEYWORDS[$lower])) {
                        continue;
                    }

                    // Must be a length
                    if (preg_match('/^-?(\d+|\.\d+)(.*?)$/D', $lower) === 1) {
                        $lengths++;
                        continue;
                    }

                    // Must be a color
                    if (strncmp($node['value'], '#', 1) === 0 || IsColor::isNamedColor($node['value'])) {
                        $replaced = true;
                        $replaceAt($ast, $idx);
                        break;
                    }

                    // We're not sure yet
                    $unknown = $idx;
                    $unknowns++;
                } elseif ($node['kind'] === 'function') {
                    $lower = strtolower($node['value']);

                    // Must be a color
                    if (isset(self::COLOR_FUNCTIONS[$lower])) {
                        $replaced = true;
                        $replaceAt($ast, $idx);
                        break;
                    }

                    // Must be a length
                    if (isset(self::LENGTH_FUNCTIONS[$lower])) {
                        $lengths++;
                        continue;
                    }

                    // We're not sure yet (and not interested in the arguments of the function)
                    $unknown = $idx;
                    $unknowns++;
                }
                // Separators are ignored
            }

            // We definitely found a color, nothing else to do
            if ($replaced) {
                $shadows[] = ValueParser::toCss($ast);
                continue;
            }

            // If the x and y offsets were not detected, the shadow is either invalid or using a variable to represent
            // more than one field in the shadow value, so we can't know what to replace.
            if ($lengths < 2) {
                $shadows[] = $shadow;
                continue;
            }

            // If no color was found, assume the shadow is relying on the browser default shadow color and append the
            // replacement color.
            if ($unknowns === 0) {
                $shadows[] = $shadow . ' ' . $replacement('currentcolor');
                continue;
            }

            // A single left-over, we assume that this is the color
            if ($unknowns === 1 && $unknown !== null) {
                $replaceAt($ast, $unknown);
                $shadows[] = ValueParser::toCss($ast);
                continue;
            }

            $shadows[] = $shadow;
        }

        return implode(', ', $shadows);
    }
}
