<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Test\Unit\Model\View;

use PHPUnit\Framework\TestCase;

/**
 * The package's templates get CompactEscaper, whose escapeHtmlAttr() output is only safe inside quoted attributes
 * and element text. This scans every template for $escaper->escapeHtmlAttr() output (and variables assigned from it)
 * echoed anywhere else: an unquoted attribute value, an attribute name, a script or style element.
 *
 * The HTML around each echo is rebuilt from the template's markup and the string literals of the PHP expression
 * that echoes it, so values concatenated into PHP strings are checked as well.
 */
class TemplateAttributeEscapingTest extends TestCase
{
    private const VALUE = "\x01";
    private const OTHER = "\x02";
    private const SAFE = ['data', 'rcdata', 'double-quoted value', 'single-quoted value'];
    private const TEMPLATES = 'src/AdminCompatibility/view/adminhtml/templates/';

    /**
     * The only templates allowed an escapeHtmlAttr() echo in attribute-name position: how many, and what guards each.
     * A guard has to make the name safe whichever escaper prints it. Any other unsafe position always fails, and so
     * does a changed count here, so a new name position cannot be added unnoticed.
     */
    private const ATTRIBUTE_NAMES = [
        // Not names: array values the scan cannot follow, stored in $cellAttributes and echoed in quoted attributes.
        self::TEMPLATES . 'grid/table.phtml' => 4,
        // data-{flag}: the flag is checked against /\A[a-z][a-z-]*\z/ right before.
        self::TEMPLATES . 'form/legacy.phtml' => 1,
        // The back link's marker: checked against /\Adata-[a-z0-9-]+\z/ right before.
        self::TEMPLATES . 'toolbar/identity.phtml' => 1,
        // The back link's marker (as above) and data-{hook}-toolbar, the hook from Toolbar::hook() (plain name or '').
        self::TEMPLATES . 'toolbar/frame.phtml' => 2,
        // data-{hook}-store and data-{hook}-context, the hook from Toolbar::hook() (plain name or '').
        self::TEMPLATES . 'toolbar/store.phtml' => 2,
        // data-generation-{name}: the keys of the template's own literal $groups array.
        self::TEMPLATES . 'product/widgets/variation-generator.phtml' => 1,
        // data-{key}: keys lowercased and checked against /\A[a-z][a-z0-9_-]*\z/ right before; others are dropped.
        self::TEMPLATES . 'ui/status-pill.phtml' => 1,
        // Action attributes: names checked against /\A[a-z][a-z0-9_-]*\z/ right before; others are dropped.
        'src/AdminShell/view/adminhtml/templates/admin/attention/items.phtml' => 1,
    ];

    public function testEscapedAttributeValuesAreOnlyEchoedInQuotedAttributesOrText(): void
    {
        $root = dirname(__DIR__, 6);
        $files = new \RegexIterator(
            new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS)),
            '~/view/.+\.phtml$~'
        );
        $problems = [];
        $count = 0;
        foreach ($files as $file) {
            $path = substr((string) $file, strlen($root) + 1);
            $found = $this->scan((string) file_get_contents((string) $file), $count);
            $isName = static fn (string $problem): bool => str_ends_with($problem, ': attribute name');
            // Every other unsafe position fails; name positions unless the template has exactly its reviewed count.
            $unsafe = array_filter($found, static fn (string $problem): bool => !$isName($problem));
            $names = array_filter($found, $isName);
            if (count($names) !== (self::ATTRIBUTE_NAMES[$path] ?? 0)) {
                array_push($unsafe, ...$names);
            }
            foreach ($unsafe as $problem) {
                $problems[] = $path . ':' . $problem;
            }
        }

        self::assertGreaterThan(1000, $count, 'The scan found too few escapeHtmlAttr() echoes.');
        self::assertSame([], $problems);
    }

    public function testDetectsUnsafePositions(): void
    {
        $count = 0;
        $template = '<?php $id = $escaper->escapeHtmlAttr($a); ?>'
            . '<a title="<?= $escaper->escapeHtmlAttr($a) ?>" data-x=\'<?= $id ?>\'><?= $escaper->escapeHtmlAttr($a) ?></a>'
            . '<a title=<?= $escaper->escapeHtmlAttr($a) ?>><?= $id ?></a>'
            . '<b <?= $escaper->escapeHtmlAttr($a) ?>></b>'
            . '<script type="application/json">{"a": "<?= $id ?>"}</script>'
            . '<?php $html = \'<i class=\' . $escaper->escapeHtmlAttr($a) . \'>\'; ?>'
            . '<?= $x ? \' data-a="\' . $escaper->escapeHtmlAttr($a) . \'"\' : \'\' ?>';

        self::assertSame(
            ['1: unquoted value', '1: unquoted value', '1: attribute name', '1: script'],
            $this->scan($template, $count)
        );
        self::assertSame(9, $count);
    }

    /**
     * @return string[] "line: context" of each unsafe echo
     */
    private function scan(string $source, int &$count): array
    {
        $tokens = array_map(
            static fn ($token): array => is_array($token) ? $token : [0, $token, 0],
            token_get_all($source)
        );
        $tainted = $this->taintedVariables($tokens);
        $html = '';
        $lines = [];
        $problems = [];
        $line = 1;
        $echo = null;
        $code = [];
        foreach ($tokens as [$id, $text, $tokenLine]) {
            $line = $tokenLine ?: $line;
            if ($id === T_INLINE_HTML) {
                $html .= $text;
            } elseif ($id === T_OPEN_TAG || $id === T_OPEN_TAG_WITH_ECHO) {
                $echo = $id === T_OPEN_TAG_WITH_ECHO;
                $code = [];
            } elseif ($id === T_CLOSE_TAG) {
                if ($echo) {
                    [$fragment, $fragmentLines] = $this->expression($code, $tainted);
                    $html .= $fragment;
                    array_push($lines, ...$fragmentLines);
                } else {
                    foreach ($this->statements($code) as $statement) {
                        [$fragment, $fragmentLines] = $this->expression($statement, $tainted);
                        if ($fragment === self::OTHER . self::VALUE && ($statement[1][1] ?? '') === '=') {
                            continue; // Assigned to a variable, whose uses are checked instead.
                        }
                        $start = str_starts_with(ltrim(str_replace([self::VALUE, self::OTHER], '', $fragment)), '<')
                            ? 'data' : 'before attribute name';
                        $this->check($fragment, $fragmentLines, $start, $problems, $count);
                    }
                }
                $echo = null;
            } elseif ($echo !== null && !in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $code[] = [$id, $text, $line];
            }
        }
        $this->check($html, $lines, 'data', $problems, $count);

        return $problems;
    }

    /**
     * Variables assigned straight from escapeHtmlAttr(), such as $id = $escaper->escapeHtmlAttr($field['id']).
     *
     * @return string[]
     */
    private function taintedVariables(array $tokens): array
    {
        $code = array_values(array_filter(
            $tokens,
            static fn (array $token): bool => !in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)
        ));
        $tainted = [];
        foreach ($code as $i => [$id, $text]) {
            if ($id === T_VARIABLE && ($code[$i + 1][1] ?? '') === '=' && $this->isCall($code, $i + 2)) {
                $end = $this->closingParenthesis($code, $i + 5);
                if (in_array($code[$end + 1][1] ?? '', [';', '?>'], true) || ($code[$end + 1][0] ?? 0) === T_CLOSE_TAG) {
                    $tainted[] = $text;
                }
            }
        }

        return array_values(array_unique($tainted));
    }

    /**
     * Splits a PHP block at statement and closure boundaries.
     *
     * @return array[]
     */
    private function statements(array $code): array
    {
        $statements = [[]];
        foreach ($code as $token) {
            if (in_array($token[1], [';', '{', '}'], true)) {
                $statements[] = [];
            } else {
                $statements[array_key_last($statements)][] = $token;
            }
        }

        return $statements;
    }

    /**
     * The HTML a PHP expression contributes: its string literals, VALUE for each escaped value and OTHER for any
     * other operand. Literals inside function arguments and arrays are not output as they are, so they are left out.
     *
     * @return array{0: string, 1: int[]} fragment and the line of each VALUE
     */
    private function expression(array $code, array $tainted): array
    {
        $html = '';
        $lines = [];
        $nesting = [];
        $count = count($code);
        for ($i = 0; $i < $count; $i++) {
            [$id, $text, $line] = $code[$i];
            if ($text === '(' || $text === '[') {
                $before = $code[$i - 1] ?? [0, '', 0];
                $nesting[] = $text === '[' || in_array($before[1], [')', ']'], true)
                    || in_array($before[0], [T_STRING, T_VARIABLE, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_ISSET,
                        T_EMPTY, T_ARRAY, T_LIST, T_FN, T_FUNCTION, T_USE], true);
            } elseif ($text === ')' || $text === ']') {
                array_pop($nesting);
            } elseif ($this->isCall($code, $i)) {
                $html .= self::VALUE;
                $lines[] = $line;
                $i = $this->closingParenthesis($code, $i + 3);
            } elseif ($id === T_VARIABLE && in_array($text, $tainted, true)
                && !in_array($code[$i + 1][1] ?? '', ['->', '[', '='], true)
            ) {
                $html .= self::VALUE;
                $lines[] = $line;
            } elseif (in_array(true, $nesting, true)) {
                continue;
            } elseif ($id === T_CONSTANT_ENCAPSED_STRING) {
                $html .= $text[0] === "'"
                    ? strtr(substr($text, 1, -1), ['\\\\' => '\\', "\\'" => "'"])
                    : stripcslashes(substr($text, 1, -1));
            } elseif ($id === T_ENCAPSED_AND_WHITESPACE) {
                $html .= stripcslashes($text);
            } elseif (in_array($id, [T_VARIABLE, T_STRING, T_LNUMBER], true)) {
                $html .= self::OTHER;
            }
        }

        return [$html, $lines];
    }

    private function isCall(array $code, int $i): bool
    {
        return ($code[$i][1] ?? '') === '$escaper' && ($code[$i + 1][1] ?? '') === '->'
            && ($code[$i + 2][1] ?? '') === 'escapeHtmlAttr' && ($code[$i + 3][1] ?? '') === '(';
    }

    private function closingParenthesis(array $code, int $open): int
    {
        $depth = 0;
        $count = count($code);
        for ($i = $open; $i < $count; $i++) {
            $depth += match ($code[$i][1]) {
                '(' => 1,
                ')' => -1,
                default => 0,
            };
            if ($depth === 0) {
                return $i;
            }
        }

        return $count - 1;
    }

    /**
     * Follows the HTML tokenizer states far enough to tell where each VALUE lands.
     *
     * @param int[] $lines
     * @param string[] $problems
     */
    private function check(string $html, array $lines, string $state, array &$problems, int &$count): void
    {
        $raw = '';
        $tag = '';
        $length = strlen($html);
        for ($i = 0; $i < $length; $i++) {
            $char = $html[$i];
            if ($char === self::VALUE) {
                $count++;
                $line = array_shift($lines);
                if (!in_array($state, self::SAFE, true)) {
                    $problems[] = $line . ': ' . match ($state) {
                        'before attribute name', 'attribute name', 'after attribute name' => 'attribute name',
                        'before value', 'unquoted value' => 'unquoted value',
                        default => $state,
                    };
                }
                if ($state === 'before value') {
                    $state = 'unquoted value';
                } elseif (in_array($state, ['before attribute name', 'after attribute name'], true)) {
                    $state = 'attribute name';
                }
                continue;
            }
            switch ($state) {
                case 'data':
                    if (substr($html, $i, 4) === '<!--') {
                        $state = 'comment';
                        $i += 3;
                    } elseif ($char === '<' && preg_match('~\G</?([a-zA-Z][a-zA-Z0-9-]*)~', $html, $match, 0, $i)) {
                        $tag = $match[0][1] === '/' ? '' : strtolower($match[1]);
                        $i += strlen($match[0]) - 1;
                        $state = 'before attribute name';
                    }
                    break;
                case 'comment':
                    if (substr($html, $i, 3) === '-->') {
                        $state = 'data';
                        $i += 2;
                    }
                    break;
                case 'script':
                case 'style':
                case 'rcdata':
                    if (strncasecmp(substr($html, $i, strlen($raw) + 2), '</' . $raw, strlen($raw) + 2) === 0) {
                        $state = 'data';
                        $i--;
                        $raw = '';
                    }
                    break;
                case 'before attribute name':
                case 'after attribute name':
                    if ($char === '>') {
                        [$state, $raw] = $this->afterTag($tag);
                    } elseif ($char === '=' && $state === 'after attribute name') {
                        $state = 'before value';
                    } elseif (!ctype_space($char) && $char !== '/') {
                        $state = 'attribute name';
                    }
                    break;
                case 'attribute name':
                    if ($char === '>') {
                        [$state, $raw] = $this->afterTag($tag);
                    } elseif ($char === '=') {
                        $state = 'before value';
                    } elseif (ctype_space($char) || $char === '/') {
                        $state = 'after attribute name';
                    }
                    break;
                case 'before value':
                    if ($char === '"') {
                        $state = 'double-quoted value';
                    } elseif ($char === "'") {
                        $state = 'single-quoted value';
                    } elseif ($char === '>') {
                        [$state, $raw] = $this->afterTag($tag);
                    } elseif (!ctype_space($char)) {
                        $state = 'unquoted value';
                    }
                    break;
                case 'double-quoted value':
                case 'single-quoted value':
                    if ($char === ($state === 'double-quoted value' ? '"' : "'")) {
                        $state = 'before attribute name';
                    }
                    break;
                case 'unquoted value':
                    if ($char === '>') {
                        [$state, $raw] = $this->afterTag($tag);
                    } elseif (ctype_space($char)) {
                        $state = 'before attribute name';
                    }
                    break;
            }
        }
    }

    /**
     * @return string[] state after a start tag closes and the element whose end tag ends it
     */
    private function afterTag(string $tag): array
    {
        return match ($tag) {
            'script', 'style' => [$tag, $tag],
            'textarea', 'title' => ['rcdata', $tag],
            default => ['data', ''],
        };
    }
}
