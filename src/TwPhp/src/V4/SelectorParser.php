<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Utils\JsString;

/**
 * Port of `selector-parser.ts`. Nodes are plain arrays with the keys of the TS objects:
 * `selector|value|combinator` => `['kind'=>…,'value'=>…]`, `complex|compound|list` => `['kind'=>…,'nodes'=>[…]]`,
 * `function` => `['kind'=>'function','value'=>…,'nodes'=>[…]]`.
 *
 * The parser builds with small mutable holder objects (the TS code mutates node lists in place and switches the list it
 * appends to) and converts to the array form at the end.
 */
final class SelectorParser
{
    // ---- node helpers -------------------------------------------------------------------------------------------------

    /** @return array{kind:string,value:string} */
    public static function selector(string $value): array
    {
        return ['kind' => 'selector', 'value' => $value];
    }

    /** @param array<string,mixed> $node */
    public static function isUniversalSelector(array $node): bool
    {
        return $node['kind'] === 'selector' && self::firstByte($node['value']) === 0x2a;
    }

    /** @param array<string,mixed> $node */
    public static function isAttributeSelector(array $node): bool
    {
        return $node['kind'] === 'selector' && self::firstByte($node['value']) === 0x5b;
    }

    /** @param array<string,mixed> $node */
    public static function isTypeSelector(array $node): bool
    {
        if ($node['kind'] !== 'selector') {
            return false;
        }

        switch (self::firstByte($node['value'])) {
            case 0x2a: // Universal selector
            case 0x26: // Nesting selector
            case 0x2e: // Class selector
            case 0x23: // ID selector
            case 0x3a: // Pseudo selector
            case 0x5b: // Attribute selector
                return false;

            // We don't fully verify whether this is actually a proper type selector, but we assume it is one if it's
            // not any of the other ones.
            default:
                return true;
        }
    }

    private static function firstByte(string $value): int
    {
        return $value === '' ? -1 : ord($value[0]);
    }

    /**
     * @param array<string,mixed> $node
     * @return array<string,mixed>
     */
    public static function cloneAstNode(array $node): array
    {
        // PHP arrays are values: a copy is a deep clone
        return $node;
    }

    // ---- printing -----------------------------------------------------------------------------------------------------

    /** @param list<array<string,mixed>> $ast */
    public static function toCss(array $ast, bool $minify = false): string
    {
        $css = '';
        foreach ($ast as $node) {
            switch ($node['kind']) {
                case 'selector':
                case 'value':
                    $css .= $node['value'];
                    break;

                case 'combinator':
                    $css .= ($minify || $node['value'] === ' ') ? $node['value'] : ' ' . $node['value'] . ' ';
                    break;

                case 'function':
                    $css .= $node['value'] . '(' . self::toCss($node['nodes'], $minify) . ')';
                    break;

                case 'complex':
                case 'compound':
                    $css .= self::toCss($node['nodes'], $minify);
                    break;

                case 'list':
                    $parts = [];
                    foreach ($node['nodes'] as $child) {
                        $parts[] = self::toCss([$child], $minify);
                    }
                    $css .= implode($minify ? ',' : ', ', $parts);
                    break;
            }
        }

        return $css;
    }

    // ---- parsing ------------------------------------------------------------------------------------------------------

    /** @return list<array<string,mixed>> */
    public static function parse(string $input): array
    {
        if (strpos($input, "\r\n") !== false) {
            $input = str_replace("\r\n", "\n", $input);
        }

        $root = new SelectorBuf('root');
        $target = $root;
        $containsCombinator = false;
        /** @var list<array{0:SelectorBuf,1:?SelectorBuf,2:bool}> $contextStack */
        $contextStack = [];
        /** @var SelectorBuf|null $currentList */
        $currentList = null;
        $buffer = '';
        $len = strlen($input);

        // `current(nodes)`
        $current = static function (array $nodes, bool $containsCombinator): SelectorBuf {
            if (count($nodes) === 1) {
                return $nodes[0];
            }
            $b = new SelectorBuf($containsCombinator ? 'complex' : 'compound');
            $b->nodes = $nodes;

            return $b;
        };

        // `append(node)`
        $append = static function (SelectorBuf $target, SelectorBuf $node): void {
            $n = count($target->nodes);
            $existing = $n > 0 ? $target->nodes[$n - 1] : null;

            if ($existing !== null && $existing->kind === 'compound') {
                $existing->nodes[] = $node;
            } elseif ($existing !== null && $existing->kind !== 'list' && $existing->kind !== 'combinator') {
                $c = new SelectorBuf('compound');
                $c->nodes = [$existing, $node];
                $target->nodes[$n - 1] = $c;
            } else {
                $target->nodes[] = $node;
            }
        };

        for ($i = 0; $i < $len; $i++) {
            $currentChar = ord($input[$i]);

            switch ($currentChar) {
                // Selector lists: `.foo, .bar`
                case 0x2c:
                    // Flush remaining buffer as a selector
                    if ($buffer !== '') {
                        $append($target, new SelectorBuf('selector', $buffer));
                        $buffer = '';
                    }

                    // Skip whitespace
                    for (; $i + 1 < $len; $i++) {
                        $peek = ord($input[$i + 1]);
                        if ($peek !== 0x0a && $peek !== 0x20 && $peek !== 0x09) {
                            break;
                        }
                    }

                    // Add nodes to the current list
                    if ($currentList !== null) {
                        $currentList->nodes[] = $current($target->nodes, $containsCombinator);
                        $target = new SelectorBuf('scratch');
                        $containsCombinator = false;
                    }
                    // Start a new list
                    else {
                        $nodes = $target->nodes;
                        $target->nodes = [];
                        $item = $current($nodes, $containsCombinator);
                        $node = new SelectorBuf('list');
                        $node->nodes = [$item];
                        $target->nodes[] = $node;
                        $currentList = $node;
                        $target = new SelectorBuf('scratch');
                        $containsCombinator = false;
                    }
                    break;

                // Combinators: `.foo .bar`, `.foo > .bar`
                case 0x3e:
                case 0x0a:
                case 0x20:
                case 0x2b:
                case 0x09:
                case 0x7e:
                    // Flush remaining buffer as a selector
                    if ($buffer !== '') {
                        $append($target, new SelectorBuf('selector', $buffer));
                        $buffer = '';
                    }

                    // Look ahead and find the end of the combinator
                    $start = $i;
                    $end = $i + 1;
                    for (; $end < $len; $end++) {
                        $peek = ord($input[$end]);
                        if (
                            $peek !== 0x3e && $peek !== 0x0a && $peek !== 0x20 && $peek !== 0x2b && $peek !== 0x09
                            && $peek !== 0x7e
                        ) {
                            break;
                        }
                    }
                    $i = $end - 1;

                    $value = JsString::trim(substr($input, $start, $end - $start));
                    if (
                        $value === ''
                        && ($target->nodes === [] || $end >= $len || ord($input[$end]) === 0x2c)
                    ) {
                        break;
                    }

                    $target->nodes[] = new SelectorBuf('combinator', $value === '' ? ' ' : $value);
                    $containsCombinator = true;
                    break;

                // Start of a function call: `.foo:not(.bar)`
                case 0x28:
                    $node = new SelectorBuf('function', $buffer);
                    $buffer = '';

                    // Functions other than these keep their contents as a single value node.
                    if ($node->value !== ':not' && $node->value !== ':where' && $node->value !== ':has' && $node->value !== ':is') {
                        $start = $i + 1;
                        $nesting = 0;

                        for ($j = $i + 1; $j < $len; $j++) {
                            $peek = ord($input[$j]);
                            if ($peek === 0x28) {
                                $nesting++;
                                continue;
                            }
                            if ($peek === 0x29) {
                                if ($nesting === 0) {
                                    $i = $j;
                                    break;
                                }
                                $nesting--;
                            }
                        }
                        $end = $i;

                        $contents = JsString::slice($input, $start, $end);

                        // `:nth-child(2n + 1 of .foo, .bar)`: the `An+B` part is an opaque value node, the selector
                        // list is parsed.
                        if ($node->value === ':nth-child' || $node->value === ':nth-last-child') {
                            $idx = strpos($contents, 'of ');
                            if ($idx !== false) {
                                $node->nodes[] = new SelectorBuf('value', substr($contents, 0, $idx + 3));
                                foreach (self::parse(substr($contents, $idx + 3)) as $child) {
                                    $node->nodes[] = SelectorBuf::fromArray($child);
                                }
                                $buffer = '';
                                $i = $end;

                                $append($target, $node);

                                break;
                            }
                        }

                        $node->nodes[] = new SelectorBuf('value', $contents);
                        $buffer = '';
                        $i = $end;

                        $append($target, $node);

                        break;
                    }

                    $append($target, $node);
                    $contextStack[] = [$target, $currentList, $containsCombinator];
                    $target = $node;
                    $containsCombinator = false;
                    $currentList = null;
                    break;

                // End of a function call: `foo(bar, baz)`
                case 0x29:
                    // Flush remaining buffer as a selector
                    if ($buffer !== '') {
                        $append($target, new SelectorBuf('selector', $buffer));
                        $buffer = '';
                    }

                    if ($currentList !== null) {
                        $currentList->nodes[] = $current($target->nodes, $containsCombinator);
                    } elseif ($containsCombinator) {
                        $c = new SelectorBuf('complex');
                        $c->nodes = $target->nodes;
                        $target->nodes = [$c];
                    }

                    $context = array_pop($contextStack);
                    $target = $context === null ? $root : $context[0];
                    $currentList = $context === null ? null : $context[1];
                    $containsCombinator = $context === null ? false : $context[2];
                    break;

                // Split compound selectors: `.foo.bar`
                case 0x2e:
                case 0x3a:
                case 0x23:
                    if ($currentChar === 0x3a && $buffer === ':') {
                        $buffer .= $input[$i];
                        break;
                    }

                    // Handle everything before as a selector and start a new selector
                    if ($buffer !== '') {
                        $append($target, new SelectorBuf('selector', $buffer));
                    }
                    $buffer = $input[$i];
                    break;

                // Attribute selector: find the matching closing bracket
                case 0x5b:
                    // Flush remaining buffer as a selector
                    if ($buffer !== '') {
                        $append($target, new SelectorBuf('selector', $buffer));
                        $buffer = '';
                    }

                    $start = $i;
                    $nesting = 0;

                    for ($j = $i + 1; $j < $len; $j++) {
                        $peek = ord($input[$j]);
                        if ($peek === 0x5b) {
                            $nesting++;
                            continue;
                        }
                        if ($peek === 0x5d) {
                            if ($nesting === 0) {
                                $i = $j;
                                break;
                            }
                            $nesting--;
                        }
                    }

                    $append($target, new SelectorBuf('selector', JsString::slice($input, $start, $i + 1)));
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

                // `&` and `*` are always selectors on their own
                case 0x26:
                case 0x2a:
                    if ($buffer !== '') {
                        $append($target, new SelectorBuf('selector', $buffer));
                        $buffer = '';
                    }
                    $append($target, new SelectorBuf('selector', $input[$i]));
                    break;

                // Escaped characters
                case 0x5c:
                    $buffer .= $input[$i] . ($i + 1 < $len ? $input[$i + 1] : 'undefined');
                    $i += 1;
                    break;

                default:
                    $buffer .= $input[$i];
            }
        }

        // Collect the remainder as a selector
        if ($buffer !== '') {
            $append($target, new SelectorBuf('selector', $buffer));
        }

        if ($currentList !== null) {
            $currentList->nodes[] = $current($target->nodes, $containsCombinator);
        } elseif ($containsCombinator) {
            $c = new SelectorBuf('complex');
            $c->nodes = $target->nodes;
            $target->nodes = [$c];
        }

        return SelectorBuf::listToArray($root->nodes);
    }
}
