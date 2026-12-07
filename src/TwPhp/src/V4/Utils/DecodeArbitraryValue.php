<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Utils;

use Hyva\TwPhp\V4\ValueParser;

/** Port of `utils/decode-arbitrary-value.ts`. */
final class DecodeArbitraryValue
{
    public static function decodeArbitraryValue(string $input): string
    {
        // There are definitely no functions in the input, so bail early
        if (strpos($input, '(') === false) {
            return self::convertUnderscoresToWhitespace($input);
        }

        $ast = ValueParser::parse($input);
        self::recursivelyDecodeArbitraryValues($ast);
        $input = ValueParser::toCss($ast);

        return MathOperators::addWhitespaceAroundMathOperators($input);
    }

    /**
     * Converts `_` to ` `, except for escaped underscores `\_` which become `_`.
     */
    private static function convertUnderscoresToWhitespace(string $input, bool $skipUnderscoreToSpace = false): string
    {
        if (strpos($input, '_') === false) {
            return $input;
        }
        $output = '';
        $len = strlen($input);
        for ($i = 0; $i < $len; $i++) {
            $char = $input[$i];

            if ($char === '\\' && $i + 1 < $len && $input[$i + 1] === '_') {
                $output .= '_';
                $i += 1;
            } elseif ($char === '_' && !$skipUnderscoreToSpace) {
                $output .= ' ';
            } else {
                $output .= $char;
            }
        }

        return $output;
    }

    /** @param list<array<string,mixed>> $ast */
    private static function recursivelyDecodeArbitraryValues(array &$ast): void
    {
        foreach ($ast as &$node) {
            switch ($node['kind']) {
                case 'function':
                    $v = $node['value'];
                    if ($v === 'url' || self::endsWith($v, '_url')) {
                        // Don't decode underscores in url() but do decode the function name
                        $node['value'] = self::convertUnderscoresToWhitespace($v);
                        break;
                    }

                    if ($v === 'var' || self::endsWith($v, '_var') || $v === 'theme' || self::endsWith($v, '_theme')) {
                        $node['value'] = self::convertUnderscoresToWhitespace($v);
                        foreach ($node['nodes'] as $i => &$child) {
                            // Don't decode underscores to spaces in the first argument of var()
                            if ($i === 0 && $child['kind'] === 'word') {
                                $child['value'] = self::convertUnderscoresToWhitespace($child['value'], true);
                                continue;
                            }
                            $one = [$child];
                            self::recursivelyDecodeArbitraryValues($one);
                            $child = $one[0];
                        }
                        unset($child);
                        break;
                    }

                    $node['value'] = self::convertUnderscoresToWhitespace($v);
                    self::recursivelyDecodeArbitraryValues($node['nodes']);
                    break;
                case 'separator':
                case 'word':
                    $node['value'] = self::convertUnderscoresToWhitespace($node['value']);
                    break;
                default:
                    throw new \Hyva\TwPhp\V4\Error('Unexpected value: ' . $node['kind']);
            }
        }
        unset($node);
    }

    private static function endsWith(string $s, string $suffix): bool
    {
        return substr($s, -strlen($suffix)) === $suffix;
    }
}
