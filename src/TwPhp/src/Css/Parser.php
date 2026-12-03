<?php

declare(strict_types=1);

namespace Hyva\TwPhp\Css;

/** Small, forgiving CSS parser producing Rule / AtRule / Decl nodes. Comments are dropped. */
final class Parser
{
    private const MAX_DEPTH = 64;

    private string $s;
    private int $i = 0;
    private int $n;

    private function __construct(string $s)
    {
        $this->s = $s;
        $this->n = strlen($s);
    }

    /** @return list<Node> */
    public static function parse(string $css): array
    {
        return (new self($css))->block(false);
    }

    /** @return list<Node> */
    private function block(bool $inner, int $depth = 0): array
    {
        if ($depth > self::MAX_DEPTH) {
            throw new \Hyva\TwPhp\CompileException('CSS is nested too deeply.');
        }
        $nodes = [];
        while (true) {
            $this->skip();
            if ($this->i >= $this->n) {
                break;
            }
            if ($this->s[$this->i] === '}') {
                $this->i++;
                if ($inner) {
                    return $nodes;
                }
                continue;
            }
            $prelude = trim($this->prelude());
            $term = $this->i < $this->n ? $this->s[$this->i] : '';
            if ($term === '{' && preg_match('/^--[^\s:]*\s*:/', $prelude, $pm)) {
                // a custom property whose value is a block (`--mixin: { a: b }`) is a declaration, not a rule
                $start = $this->i;
                $this->i++;
                $this->skipBraces();
                $nodes[] = new Decl(trim(substr($pm[0], 0, -1)), trim(substr($prelude, strlen($pm[0]))) . substr($this->s, $start, $this->i - $start), false);
                continue;
            }
            if ($term === '{') {
                $this->i++;
                $children = $this->block(true, $depth + 1);
                if ($prelude !== '' && $prelude[0] === '@') {
                    [$name, $params] = self::splitAt($prelude);
                    $nodes[] = new AtRule($name, $params, $children);
                } else {
                    $nodes[] = new Rule($prelude, $children);
                }
                continue;
            }
            if ($term === ';') {
                $this->i++;
            }
            if ($prelude === '') {
                continue;
            }
            if ($prelude[0] === '@') {
                [$name, $params] = self::splitAt($prelude);
                $nodes[] = new AtRule($name, $params, null);
                continue;
            }
            $colon = strpos($prelude, ':');
            if ($colon === false) {
                continue;
            }
            $prop = trim((string) substr($prelude, 0, $colon));
            $value = trim((string) substr($prelude, $colon + 1));
            $important = false;
            if (preg_match('/(?<!\\\\)\s*!\s*important\s*$/i', $value, $m)) {
                $important = true;
                $value = (string) substr($value, 0, -strlen($m[0]));
            }
            $nodes[] = new Decl($prop, $value, $important);
        }
        return $nodes;
    }

    /** @return array{0:string,1:string} */
    private static function splitAt(string $prelude): array
    {
        if (preg_match('/^@([^\s({]+)\s*(.*)$/s', $prelude, $m)) {
            return [$m[1], trim($m[2])];
        }
        return [(string) substr($prelude, 1), ''];
    }

    private function skip(): void
    {
        while ($this->i < $this->n) {
            $i = $this->i;
            $c = $this->s[$i];
            if ($c === ' ' || $c === "\n" || $c === "\t" || $c === "\r" || $c === "\f") {
                $this->i++;
            } elseif ($c === '/' && ($this->s[$i + 1] ?? '') === '*') {
                $this->comment();
            } else {
                return;
            }
        }
    }

    private function comment(): void
    {
        $end = strpos($this->s, '*/', $this->i + 2);
        $this->i = $end === false ? $this->n : $end + 2;
    }

    private function prelude(): string
    {
        $buf = '';
        $depth = 0;
        while ($this->i < $this->n) {
            $len = strcspn($this->s, "\\\"'/()[];{}", $this->i);
            if ($len > 0) {
                $buf .= substr($this->s, $this->i, $len);
                $this->i += $len;
                if ($this->i >= $this->n) {
                    break;
                }
            }
            $c = $this->s[$this->i];
            if ($c === '\\') {
                $buf .= substr($this->s, $this->i, 2);
                $this->i += 2;
            } elseif ($c === '"' || $c === "'") {
                $buf .= $this->string($c);
            } elseif ($c === '/') {
                if (($this->s[$this->i + 1] ?? '') === '*') {
                    $this->comment();
                } else {
                    $buf .= $c;
                    $this->i++;
                }
            } elseif ($c === '(' || $c === '[') {
                $depth++;
                $buf .= $c;
                $this->i++;
            } elseif ($c === ')' || $c === ']') {
                if ($depth > 0) {
                    $depth--;
                }
                $buf .= $c;
                $this->i++;
            } elseif ($depth === 0) {
                break; // ; { }
            } else {
                $buf .= $c;
                $this->i++;
            }
        }
        return $buf;
    }

    /** Moves past the `}` that closes a block whose `{` was just consumed (strings, comments and escapes are skipped). */
    private function skipBraces(): void
    {
        $depth = 1;
        while ($this->i < $this->n && $depth > 0) {
            $c = $this->s[$this->i];
            if ($c === '\\') {
                $this->i += 2;
            } elseif ($c === '"' || $c === "'") {
                $this->string($c);
            } elseif ($c === '/' && ($this->s[$this->i + 1] ?? '') === '*') {
                $this->comment();
            } else {
                $depth += $c === '{' ? 1 : ($c === '}' ? -1 : 0);
                $this->i++;
            }
        }
    }

    private function string(string $q): string
    {
        $start = $this->i;
        $this->i++;
        while ($this->i < $this->n) {
            $c = $this->s[$this->i];
            if ($c === '\\') {
                $this->i += 2;
                continue;
            }
            $this->i++;
            if ($c === $q) {
                break;
            }
        }
        return (string) substr($this->s, $start, $this->i - $start);
    }
}
