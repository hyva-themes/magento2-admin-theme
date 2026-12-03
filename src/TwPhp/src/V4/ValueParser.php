<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Utils\JsString;

/**
 * Port of `value-parser.ts`. Nodes are plain arrays with the keys of the TS objects:
 * `['kind'=>'word','value'=>…]`, `['kind'=>'separator','value'=>…]`, `['kind'=>'function','value'=>…,'nodes'=>[…]]`.
 */
final class ValueParser
{
    /** @return array{kind:string,value:string} */
    public static function word(string $value): array
    {
        return ['kind' => 'word', 'value' => $value];
    }

    /** @return array{kind:string,value:string} */
    public static function separator(string $value): array
    {
        return ['kind' => 'separator', 'value' => $value];
    }

    /** @param list<array<string,mixed>> $ast */
    public static function toCss(array $ast): string
    {
        $css = '';
        foreach ($ast as $node) {
            if ($node['kind'] === 'function') {
                $css .= $node['value'] . '(' . self::toCss($node['nodes']) . ')';
            } else {
                $css .= $node['value'];
            }
        }
        return $css;
    }

    /** @return list<array<string,mixed>> */
    public static function parse(string $input): array
    {
        if (strpos($input, "\r\n") !== false) {
            $input = str_replace("\r\n", "\n", $input);
        }

        $ast = [];
        /** @var list<array<mixed>> $stack references to the `nodes` lists of the open functions */
        $stack = [];
        $cur = &$ast; // list that receives the next node
        $buffer = '';
        $len = strlen($input);

        for ($i = 0; $i < $len; $i++) {
            $currentChar = ord($input[$i]);

            switch ($currentChar) {
                // An escaped character is consumed together with the backslash.
                case 0x5c:
                    $buffer .= $input[$i] . ($i + 1 < $len ? $input[$i + 1] : 'undefined');
                    $i++;
                    break;

                // `/` is a word of its own.
                case 0x2f:
                    if ($buffer !== '') {
                        $cur[] = ['kind' => 'word', 'value' => $buffer];
                        $buffer = '';
                    }
                    $cur[] = ['kind' => 'word', 'value' => '/'];
                    break;

                // Separators: `:`, `,`, `=`, `>`, `<`, newline, space and tab are bundled.
                case 0x3a:
                case 0x2c:
                case 0x3d:
                case 0x3e:
                case 0x3c:
                case 0x0a:
                case 0x20:
                case 0x09:
                    if ($buffer !== '') {
                        $cur[] = ['kind' => 'word', 'value' => $buffer];
                        $buffer = '';
                    }

                    $start = $i;
                    $end = $i + 1;
                    for (; $end < $len; $end++) {
                        $peek = ord($input[$end]);
                        if (
                            $peek !== 0x3a && $peek !== 0x2c && $peek !== 0x3d && $peek !== 0x3e
                            && $peek !== 0x3c && $peek !== 0x0a && $peek !== 0x20 && $peek !== 0x09
                        ) {
                            break;
                        }
                    }
                    $i = $end - 1;

                    $cur[] = ['kind' => 'separator', 'value' => substr($input, $start, $end - $start)];
                    break;

                // Strings
                case 0x27:
                case 0x22:
                    $start = $i;
                    for ($j = $i + 1; $j < $len; $j++) {
                        $peek = ord($input[$j]);
                        if ($peek === 0x5c) {
                            $j += 1;
                        } elseif ($peek === $currentChar) {
                            $i = $j;
                            break;
                        }
                    }
                    $buffer .= JsString::slice($input, $start, $i + 1);
                    break;

                // Start of a function call
                case 0x28:
                    $cur[] = ['kind' => 'function', 'value' => $buffer, 'nodes' => []];
                    $buffer = '';
                    end($cur);
                    $k = key($cur);
                    $stack[] = &$cur[$k]['nodes'];
                    $cur = &$cur[$k]['nodes'];
                    break;

                // End of a function call
                case 0x29:
                    $open = $stack !== [];
                    if ($buffer !== '') {
                        if ($open) {
                            $cur[] = ['kind' => 'word', 'value' => $buffer];
                        }
                        $buffer = '';
                    }
                    if ($open) {
                        array_pop($stack);
                    }
                    if ($stack !== []) {
                        $top = count($stack) - 1;
                        $cur = &$stack[$top];
                    } else {
                        $cur = &$ast;
                    }
                    break;

                default:
                    $buffer .= $input[$i];
            }
        }

        // Collect the remainder as a word
        if ($buffer !== '') {
            $ast[] = ['kind' => 'word', 'value' => $buffer];
        }

        unset($cur, $stack);

        return $ast;
    }
}
