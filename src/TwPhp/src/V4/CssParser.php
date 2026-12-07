<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Ast\Comment;
use Hyva\TwPhp\V4\Ast\Declaration;
use Hyva\TwPhp\V4\Ast\Node;

/**
 * Port of `css-parser.ts`. Works on bytes (all delimiters are ASCII, which never occurs inside a UTF-8 multi-byte
 * sequence); `src`/`dst` offsets are therefore byte offsets.
 */
final class CssParser
{
    /**
     * Deepest block nesting the parser accepts (CWE-674/CWE-400: nested braces cost quadratic time and memory). The
     * {@see Compiler} sets it from `limits.maxNesting` for the duration of a build; 0 = unlimited (the bare engine, tests).
     *
     * @var int
     */
    public static $maxDepth = 0;

    /**
     * @param string|null $from file name; when given, nodes carry `src`/`dst` = `[Source, start, end]`
     * @return list<Node>
     */
    public static function parse(string $input, ?string $from = null): array
    {
        $source = $from !== null && $from !== '' ? new Source($from, $input) : null;

        // Note: it is important that any transformations of the input string *before* processing do NOT change the
        // length of the string. This would invalidate the mechanism used to track source locations.
        if (strncmp($input, "\xEF\xBB\xBF", 3) === 0) {
            $input = '   ' . substr($input, 3);
        }

        $len = strlen($input);

        /** @var list<Node> $ast */
        $ast = [];
        /** @var list<Comment> $licenseComments */
        $licenseComments = [];

        /** @var list<Node|null> $stack */
        $stack = [];

        /** @var Node|null $parent a StyleRule or AtRule */
        $parent = null;
        $node = null;

        $buffer = '';
        $closingBracketStack = '';

        // The start of the first non-whitespace character in the buffer
        $bufferStart = 0;

        for ($i = 0; $i < $len; $i++) {
            $c = $input[$i];

            // Skip over the CR in CRLF. This allows code below to only check for a line break even if we're looking
            // at a Windows newline. Peeking the input still has to check for CRLF but that happens less often.
            if ($c === "\r") {
                if (($input[$i + 1] ?? '') === "\n") {
                    continue;
                }
            }

            // Current character is a `\` therefore the next character is escaped, consume it together with the next
            // character and continue.
            if ($c === '\\') {
                if ($buffer === '') {
                    $bufferStart = $i;
                }
                $buffer .= substr($input, $i, 2);
                $i += 1;
            }

            // Start of a comment.
            elseif ($c === '/' && ($input[$i + 1] ?? '') === '*') {
                $start = $i;
                $ended = false;

                for ($j = $i + 2; $j < $len; $j++) {
                    $p = $input[$j];

                    // Current character is a `\` therefore the next character is escaped.
                    if ($p === '\\') {
                        $j += 1;
                    }

                    // End of the comment
                    elseif ($p === '*' && ($input[$j + 1] ?? '') === '/') {
                        $i = $j + 1;
                        $ended = true;
                        break;
                    }
                }

                // Collect all license comments so that we can hoist them to the top of the AST.
                if ($ended && ($input[$start + 2] ?? '') === '!') {
                    $comment = new Comment(substr($input, $start + 2, $i + 1 - $start - 4));
                    $licenseComments[] = $comment;

                    if ($source !== null) {
                        $comment->src = [$source, $start, $i + 1];
                        $comment->dst = [$source, $start, $i + 1];
                    }
                }
            }

            // Start of a string.
            elseif ($c === "'" || $c === '"') {
                $end = self::parseString($input, $len, $i, $c, $source);

                // Adjust `buffer` to include the string.
                $buffer .= substr($input, $i, $end - $i + 1);
                $i = $end;
            }

            // Skip whitespace if the next character is also whitespace. This allows us to reduce the amount of
            // whitespace in the AST.
            elseif (
                ($c === ' ' || $c === "\n" || $c === "\t")
                && ($p = ($input[$i + 1] ?? '')) !== ''
                && ($p === ' ' || $p === "\n" || $p === "\t" || ($p === "\r" && ($input[$i + 2] ?? '') === "\n"))
            ) {
                continue;
            }

            // Replace new lines with spaces.
            elseif ($c === "\n") {
                if ($buffer === '') {
                    continue;
                }

                $p = $buffer[strlen($buffer) - 1];
                if ($p !== ' ' && $p !== "\n" && $p !== "\t") {
                    $buffer .= ' ';
                }
            }

            // Start of a custom property.
            //
            // Custom properties are very permissive and can contain almost any character, even `;` and `}`.
            // Therefore we have to make sure that we are at the correct "end" of the custom property by making sure
            // everything is balanced.
            elseif ($c === '-' && ($input[$i + 1] ?? '') === '-' && $buffer === '') {
                $cbs = '';

                $start = $i;
                $colonIdx = -1;

                for ($j = $i + 2; $j < $len; $j++) {
                    $p = $input[$j];

                    // Current character is a `\` therefore the next character is escaped.
                    if ($p === '\\') {
                        $j += 1;
                    }

                    // Start of a string.
                    elseif ($p === "'" || $p === '"') {
                        $j = self::parseString($input, $len, $j, $p, $source);
                    }

                    // Start of a comment.
                    elseif ($p === '/' && ($input[$j + 1] ?? '') === '*') {
                        for ($k = $j + 2; $k < $len; $k++) {
                            $q = $input[$k];
                            // Current character is a `\` therefore the next character is escaped.
                            if ($q === '\\') {
                                $k += 1;
                            }

                            // End of the comment
                            elseif ($q === '*' && ($input[$k + 1] ?? '') === '/') {
                                $j = $k + 1;
                                break;
                            }
                        }
                    }

                    // End of the "property" of the property-value pair.
                    elseif ($colonIdx === -1 && $p === ':') {
                        $colonIdx = strlen($buffer) + $j - $start;
                    }

                    // End of the custom property.
                    elseif ($p === ';' && $cbs === '') {
                        $buffer .= substr($input, $start, $j - $start);
                        $i = $j;
                        break;
                    }

                    // Start of a block.
                    elseif ($p === '(') {
                        $cbs .= ')';
                    } elseif ($p === '[') {
                        $cbs .= ']';
                    } elseif ($p === '{') {
                        $cbs .= '}';
                    }

                    // End of the custom property if didn't use a `;` to end the custom property.
                    elseif (($p === '}' || $len - 1 === $j) && $cbs === '') {
                        $i = $j - 1;
                        $buffer .= substr($input, $start, $j - $start);
                        break;
                    }

                    // End of a block.
                    elseif ($p === ')' || $p === ']' || $p === '}') {
                        if ($cbs !== '' && $p === $cbs[strlen($cbs) - 1]) {
                            $cbs = (string) substr($cbs, 0, -1);
                        }
                    }
                }

                $declaration = self::parseDeclaration($buffer, $colonIdx);
                if ($declaration === null) {
                    throw new CssSyntaxError('Invalid custom property, expected a value', $source !== null ? [$source, $start, $i] : null);
                }

                if ($source !== null) {
                    $declaration->src = [$source, $start, $i];
                    $declaration->dst = [$source, $start, $i];
                }

                if ($parent !== null) {
                    $parent->nodes[] = $declaration;
                } else {
                    $ast[] = $declaration;
                }

                $buffer = '';
            }

            // End of a body-less at-rule.
            //
            // E.g.: `@charset "UTF-8";`
            elseif ($c === ';' && $buffer !== '' && $buffer[0] === '@') {
                $node = self::parseAtRule($buffer);

                if ($source !== null) {
                    $node->src = [$source, $bufferStart, $i];
                    $node->dst = [$source, $bufferStart, $i];
                }

                // At-rule is nested inside of a rule, attach it to the parent.
                if ($parent !== null) {
                    $parent->nodes[] = $node;
                }

                // We are the root node which means we are done with the current node.
                else {
                    $ast[] = $node;
                }

                // Reset the state for the next node.
                $buffer = '';
                $node = null;
            }

            // End of a declaration.
            //
            // E.g.: `color: red;`
            elseif ($c === ';' && ($closingBracketStack === '' || $closingBracketStack[strlen($closingBracketStack) - 1] !== ')')) {
                $declaration = self::parseDeclaration($buffer);
                if ($declaration === null) {
                    if ($buffer === '') {
                        continue;
                    }
                    throw new CssSyntaxError('Invalid declaration: `' . self::trim($buffer) . '`', $source !== null ? [$source, $bufferStart, $i] : null);
                }

                if ($source !== null) {
                    $declaration->src = [$source, $bufferStart, $i];
                    $declaration->dst = [$source, $bufferStart, $i];
                }

                if ($parent !== null) {
                    $parent->nodes[] = $declaration;
                } else {
                    $ast[] = $declaration;
                }

                $buffer = '';
            }

            // Start of a block.
            elseif ($c === '{' && ($closingBracketStack === '' || $closingBracketStack[strlen($closingBracketStack) - 1] !== ')')) {
                $closingBracketStack .= '}';

                // At this point `buffer` should resemble a selector or an at-rule.
                $node = AstUtil::rule(self::trim($buffer));

                // Track the source location for source maps
                if ($source !== null) {
                    $node->src = [$source, $bufferStart, $i];
                    $node->dst = [$source, $bufferStart, $i];
                }

                // Attach the rule to the parent in case it's nested.
                if ($parent !== null) {
                    $parent->nodes[] = $node;
                }

                // Push the parent node to the stack, so that we can go back once the nested nodes are done.
                $stack[] = $parent;
                if (self::$maxDepth > 0 && count($stack) > self::$maxDepth) {
                    throw new CssSyntaxError('CSS is nested too deeply (limits.maxNesting = ' . self::$maxDepth . ').', $source !== null ? [$source, $i, $i] : null);
                }

                // Make the current node the new parent, so that nested nodes can be attached to it.
                $parent = $node;

                // Reset the state for the next node.
                $buffer = '';
                $node = null;
            }

            // End of a block.
            elseif ($c === '}' && ($closingBracketStack === '' || $closingBracketStack[strlen($closingBracketStack) - 1] !== ')')) {
                if ($closingBracketStack === '') {
                    throw new CssSyntaxError('Missing opening {', $source !== null ? [$source, $i, $i] : null);
                }

                $closingBracketStack = (string) substr($closingBracketStack, 0, -1);

                // When we hit a `}` and `buffer` is filled in, then it means that we did not complete the previous
                // node yet. This means that we hit a declaration without a `;` at the end.
                if ($buffer !== '') {
                    // This can happen for nested at-rules, e.g.: `@layer foo { @tailwind utilities }`
                    if ($buffer[0] === '@') {
                        $node = self::parseAtRule($buffer);

                        // Track the source location for source maps
                        if ($source !== null) {
                            $node->src = [$source, $bufferStart, $i];
                            $node->dst = [$source, $bufferStart, $i];
                        }

                        // At-rule is nested inside of a rule, attach it to the parent.
                        if ($parent !== null) {
                            $parent->nodes[] = $node;
                        }

                        // We are the root node which means we are done with the current node.
                        else {
                            $ast[] = $node;
                        }

                        // Reset the state for the next node.
                        $buffer = '';
                        $node = null;
                    }

                    // But it can also happen for declarations, e.g.: `.foo { color: red }`
                    else {
                        // Split `buffer` into a `property` and a `value`. At this point the comments are already
                        // removed which means that we don't have to worry about `:` inside of comments.
                        $colonPos = strpos($buffer, ':');
                        $colonIdx = $colonPos === false ? -1 : $colonPos;

                        // Attach the declaration to the parent.
                        if ($parent !== null) {
                            $decl = self::parseDeclaration($buffer, $colonIdx);
                            if ($decl === null) {
                                throw new CssSyntaxError('Invalid declaration: `' . self::trim($buffer) . '`', $source !== null ? [$source, $bufferStart, $i] : null);
                            }

                            if ($source !== null) {
                                $decl->src = [$source, $bufferStart, $i];
                                $decl->dst = [$source, $bufferStart, $i];
                            }

                            $parent->nodes[] = $decl;
                        }
                    }
                }

                // We are done with the current node, which means we can go up one level in the stack.
                $grandParent = $stack === [] ? null : array_pop($stack);

                // We are the root node which means we are done and continue with the next node.
                if ($grandParent === null && $parent !== null) {
                    $ast[] = $parent;
                }

                // Go up one level in the stack.
                $parent = $grandParent;

                // Reset the state for the next node.
                $buffer = '';
                $node = null;
            }

            // `(`
            elseif ($c === '(') {
                $closingBracketStack .= ')';
                $buffer .= '(';
            }

            // `)`
            elseif ($c === ')') {
                if ($closingBracketStack === '' || $closingBracketStack[strlen($closingBracketStack) - 1] !== ')') {
                    throw new CssSyntaxError('Missing opening (', $source !== null ? [$source, $i, $i] : null);
                }

                $closingBracketStack = (string) substr($closingBracketStack, 0, -1);
                $buffer .= ')';
            }

            // Any other character is part of the current node.
            else {
                // Skip whitespace at the start of a new node.
                if ($buffer === '' && ($c === ' ' || $c === "\n" || $c === "\t")) {
                    continue;
                }

                if ($buffer === '') {
                    $bufferStart = $i;
                }

                $buffer .= $c;
            }
        }

        // If we have a leftover `buffer` that happens to start with an `@` then it means that we have an at-rule that
        // is not terminated with a semicolon at the end of the input.
        if ($buffer !== '' && $buffer[0] === '@') {
            $node = self::parseAtRule($buffer);

            // Track the source location for source maps
            if ($source !== null) {
                $node->src = [$source, $bufferStart, $len];
                $node->dst = [$source, $bufferStart, $len];
            }

            $ast[] = $node;
        }

        // When we are done parsing then everything should be balanced. If we still have a leftover `parent`, then it
        // means that we have an unterminated block.
        if ($closingBracketStack !== '' && $parent !== null) {
            if ($parent->kind() === 'rule') {
                throw new CssSyntaxError('Missing closing } at ' . $parent->selector, $parent->src !== null ? [$parent->src[0], $parent->src[1], $parent->src[1]] : null);
            }
            if ($parent->kind() === 'at-rule') {
                throw new CssSyntaxError('Missing closing } at ' . $parent->name . ' ' . $parent->params, $parent->src !== null ? [$parent->src[0], $parent->src[1], $parent->src[1]] : null);
            }
        }

        if ($licenseComments !== []) {
            return array_merge($licenseComments, $ast);
        }

        return $ast;
    }

    /**
     * @param list<Node> $nodes
     */
    public static function parseAtRule(string $buffer, array $nodes = []): AtRule
    {
        $name = $buffer;
        $params = '';

        // Assumption: The smallest at-rule in CSS right now is `@page`, this means that we can always skip the first 5
        //             characters and start at the sixth (at index 5).
        //
        // There is a chance someone is using a shorter at-rule, in that case we have to adjust this number back to 2,
        // e.g.: `@x`.
        $len = strlen($buffer);
        for ($i = 5 /* '@page'.length */; $i < $len; $i++) {
            $c = $buffer[$i];
            if ($c === ' ' || $c === "\t" || $c === '(') {
                $name = substr($buffer, 0, $i);
                $params = substr($buffer, $i);
                break;
            }
        }

        return AstUtil::atRule(self::trim($name), self::trim($params), $nodes);
    }

    /**
     * @param int|null $colonIdx null = look it up
     */
    private static function parseDeclaration(string $buffer, ?int $colonIdx = null): ?Declaration
    {
        if ($colonIdx === null) {
            $p = strpos($buffer, ':');
            $colonIdx = $p === false ? -1 : $p;
        }
        if ($colonIdx === -1) {
            return null;
        }
        $importantIdx = $colonIdx + 1 > strlen($buffer) ? false : strpos($buffer, '!important', $colonIdx + 1);

        return AstUtil::decl(
            self::trim((string) substr($buffer, 0, $colonIdx)),
            self::trim($importantIdx === false
                ? (string) substr($buffer, $colonIdx + 1)
                : (string) substr($buffer, $colonIdx + 1, $importantIdx - $colonIdx - 1)),
            $importantIdx !== false
        );
    }

    /**
     * @param string $quoteChar `'` or `"`
     */
    private static function parseString(string $input, int $len, int $startIdx, string $quoteChar, ?Source $source = null): int
    {
        // We need to ensure that the closing quote is the same as the opening quote.
        for ($i = $startIdx + 1; $i < $len; $i++) {
            $p = $input[$i];

            // Current character is a `\` therefore the next character is escaped.
            if ($p === '\\') {
                $i += 1;
            }

            // End of the string.
            elseif ($p === $quoteChar) {
                return $i;
            }

            // End of the line without ending the string but with a `;` at the end.
            elseif (
                $p === ';'
                && (($input[$i + 1] ?? '') === "\n"
                    || (($input[$i + 1] ?? '') === "\r" && ($input[$i + 2] ?? '') === "\n"))
            ) {
                throw new CssSyntaxError('Unterminated string: ' . substr($input, $startIdx, $i + 1 - $startIdx) . $quoteChar, $source !== null ? [$source, $startIdx, $i + 1] : null);
            }

            // End of the line without ending the string.
            elseif ($p === "\n" || ($p === "\r" && ($input[$i + 1] ?? '') === "\n")) {
                throw new CssSyntaxError('Unterminated string: ' . substr($input, $startIdx, $i - $startIdx) . $quoteChar, $source !== null ? [$source, $startIdx, $i + 1] : null);
            }
        }

        return $startIdx;
    }

    /** `String.prototype.trim` (ASCII whitespace incl. \v \f, no NUL, plus the Unicode space separators and BOM). */
    public static function trim(string $s): string
    {
        $s = trim($s, " \t\n\r\x0B\x0C");
        if ($s === '') {
            return $s;
        }
        if (ord($s[0]) < 0x80 && ord($s[strlen($s) - 1]) < 0x80) {
            return $s;
        }
        $r = preg_replace('/^[\s\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+|[\s\x{A0}\x{1680}\x{2000}-\x{200A}\x{2028}\x{2029}\x{202F}\x{205F}\x{3000}\x{FEFF}]+$/u', '', $s);

        return $r ?? $s;
    }
}
