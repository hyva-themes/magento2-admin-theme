<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Css;

final class Printer
{
    /**
     * Output hardening: a literal `<` can never appear in printed CSS, so the result can't close a
     * surrounding <style> element (`</style>`) or open an HTML comment (`<!--`). `\3c ` is the CSS escape
     * for `<` and is valid in identifiers, strings and urls. A comparison operator (`<` followed by whitespace or
     * `=`, as in `@container (width < 48rem)`) stays as it is, like in {@see \Hyva\TwPhp\V4\HtmlSafe}: the escape
     * would make the query invalid, and `< ` or `<=` can't start a tag or comment.
     */
    private static function esc(string $s): string
    {
        if (strpos($s, '<') === false) {
            return $s;
        }
        // `\<` is already an escape: replace the pair, otherwise the backslash would escape our own escape.
        return (string)preg_replace_callback('/(\\\\*)<(?![\\s=])/', static function (array $m): string {
            $slashes = strlen($m[1]);
            return str_repeat('\\', $slashes - ($slashes % 2)) . '\\3c ';
        }, $s);
    }

    /** @param list<Node> $nodes */
    public static function print(array $nodes, bool $minify = false): string
    {
        $parts = [];
        foreach ($nodes as $n) {
            $s = self::node($n, 0, $minify);
            if ($s !== '') {
                $parts[] = $s;
            }
        }
        return $minify ? implode('', $parts) : implode("\n\n", $parts) . ($parts ? "\n" : '');
    }

    private static function node(Node $n, int $d, bool $min): string
    {
        $ind = $min ? '' : str_repeat('  ', $d);
        if ($n instanceof Decl) {
            $imp = $n->important ? ($min ? '!important' : ' !important') : '';
            return $ind . self::esc($n->prop) . ($min ? ':' : ': ') . self::esc($n->value) . $imp . ';';
        }
        if ($n instanceof Rule) {
            $body = self::block($n->nodes, $d + 1, $min);
            if ($body === '') {
                return '';
            }
            return $min
                ? self::esc($n->selector) . '{' . $body . '}'
                : $ind . self::esc($n->selector) . " {\n" . $body . "\n" . $ind . '}';
        }
        /** @var AtRule $n */
        $head = '@' . self::esc($n->name) . ($n->params !== '' ? ' ' . self::esc($n->params) : '');
        if ($n->nodes === null) {
            return $ind . $head . ';';
        }
        $body = self::block($n->nodes, $d + 1, $min);
        if ($body === '') {
            return $n->keepEmpty ? ($min ? $head . '{}' : $ind . $head . ' {}') : '';
        }
        return $min
            ? $head . '{' . $body . '}'
            : $ind . $head . " {\n" . $body . "\n" . $ind . '}';
    }

    /** @param list<Node> $nodes */
    private static function block(array $nodes, int $d, bool $min): string
    {
        $lines = [];
        $last = count($nodes) - 1;
        foreach ($nodes as $k => $c) {
            $s = self::node($c, $d, $min);
            // the last declaration of a block has no `;` of its own in PostCSS: a value that ends in `;` (`[color:red;]`) keeps just that one
            if (!$min && $k === $last && $c instanceof Decl && !$c->important && substr($c->value, -1) === ';') {
                $s = (string) substr($s, 0, -1);
            }
            if ($s !== '') {
                $lines[] = $s;
            }
        }
        if ($min) {
            $s = implode('', $lines);
            return substr_compare($s, ';', -strlen(';')) === 0 ? (string) substr($s, 0, -1) : $s;
        }
        return implode("\n", $lines);
    }
}
