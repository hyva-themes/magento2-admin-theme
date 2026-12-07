<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Css;

use Hyva\TwPhp\CompileException;
use Hyva\TwPhp\V3\Theme\Theme;
use Hyva\TwPhp\Util\Color;
use Hyva\TwPhp\Util\Screens;
use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;

/**
 * Resolves `theme(...)` and `screen(...)` in declaration values and at-rule params
 * (port of Tailwind's evaluateTailwindFunctions).
 */
final class Functions
{
    private Theme $theme;

    public function __construct(Theme $theme)
    {
        $this->theme = $theme;
    }

    /** @param list<Node> $nodes */
    public function process(array $nodes): void
    {
        foreach ($nodes as $n) {
            $this->node($n);
        }
    }

    private function node(Node $n): void
    {
        if ($n instanceof Decl) {
            if (strpos($n->value, 'theme(') !== false || strpos($n->value, 'screen(') !== false) {
                $n->value = $this->resolve($n->value);
            }
        } elseif ($n instanceof Rule) {
            foreach ($n->nodes as $c) {
                $this->node($c);
            }
        } elseif ($n instanceof AtRule) {
            if (strpos($n->params, 'theme(') !== false || strpos($n->params, 'screen(') !== false) {
                $n->params = $this->resolve($n->params);
            }
            if ($n->nodes !== null) {
                foreach ($n->nodes as $c) {
                    $this->node($c);
                }
            }
        }
    }

    /**
     * Replaces every `theme()` / `screen()` call in a value, innermost calls first. Like postcss-value-parser, calls inside
     * string literals and inside an unquoted `url(...)` are not functions and stay as they are.
     */
    public function resolve(string $value): string
    {
        $out = '';
        $i = 0;
        $n = strlen($value);
        while ($i < $n) {
            $c = $value[$i];
            if ($c === '"' || $c === "'") {
                $j = $i + 1;
                while ($j < $n && $value[$j] !== $c) {
                    $j += $value[$j] === '\\' ? 2 : 1;
                }
                $out .= substr($value, $i, $j + 1 - $i);
                $i = $j + 1;
                continue;
            }
            if (($c === 't' || $c === 's' || $c === 'u' || $c === 'U') && ($i === 0 || !preg_match('/[\w-]/', $value[$i - 1]))) {
                if (preg_match('/\G(theme|screen)\(/', $value, $m, 0, $i)) {
                    $open = $i + strlen($m[1]);
                    $end = $this->matchParen($value, $open);
                    if ($end !== null) {
                        $inner = $this->resolve(substr($value, $open + 1, $end - $open - 1));
                        $out .= $m[1] === 'theme' ? $this->themeFn($inner) : $this->screenFn($inner);
                        $i = $end + 1;
                        continue;
                    }
                } elseif (preg_match('/\Gurl\(\s*(?![\s"\'])/i', $value, $m, 0, $i)) {
                    // unquoted url(): its content is one word
                    $j = $i + strlen($m[0]);
                    while ($j < $n && $value[$j] !== ')') {
                        $j += $value[$j] === '\\' ? 2 : 1;
                    }
                    $out .= substr($value, $i, $j + 1 - $i);
                    $i = $j + 1;
                    continue;
                }
            }
            $out .= $c;
            $i++;
        }
        return $out;
    }

    private function matchParen(string $s, int $open): ?int
    {
        $depth = 0;
        $quote = '';
        $n = strlen($s);
        for ($i = $open; $i < $n; $i++) {
            $c = $s[$i];
            if ($quote !== '') {
                if ($c === '\\') {
                    $i++;
                } elseif ($c === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(') {
                $depth++;
            } elseif ($c === ')') {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    private function screenFn(string $args): string
    {
        $name = (string)preg_replace(['/^[\'"]+/', '/[\'"]+$/'], '', trim($args));
        foreach (Screens::normalize($this->theme->get('screens', [])) as $s) {
            if ($s['name'] === $name) {
                return $s['query'];
            }
        }
        throw new CompileException("The '$name' screen does not exist in your theme.");
    }

    private function themeFn(string $args): string
    {
        $parts = array_map('trim', Str::splitTop($args, ','));
        $path = array_shift($parts);
        $default = $parts === [] ? null : $parts;

        // [path] and, when the path ends in `/ alpha`, [path-without-alpha, alpha]; the first valid one wins
        $path = (string)preg_replace(['/^[\'"]+/', '/[\'"]+$/'], '', (string)$path);
        $candidates = [[$path, null]];
        if (preg_match('/^([^\s]+)(?![^\[]*\])(?:\s*\/\s*([^\/\s]+))$/', $path, $m)) {
            $candidates[] = [$m[1], $m[2]];
        }
        $results = [];
        foreach ($candidates as [$p, $alpha]) {
            $r = $this->validatePath($p, $default);
            $r['alpha'] = $alpha;
            $results[] = $r;
        }
        $result = $results[0];
        foreach ($results as $r) {
            if ($r['valid']) {
                $result = $r;
                break;
            }
        }
        if (!$result['valid']) {
            throw new CompileException($result['error']);
        }
        $value = $result['value'];
        $alpha = $result['alpha'];
        $isFn = is_string($value) && strpos($value, '<alpha-value>') !== false;
        if ($alpha !== null || $isFn) {
            $alpha ??= '1';
            if ($isFn) {
                $value = str_replace('<alpha-value>', $alpha, $value);
            } else {
                $value = Color::withAlphaValue($value, $alpha) ?? $value;
            }
        }
        return (string)$value;
    }

    /**
     * @param list<string>|null $default
     * @return array{valid:bool,value?:string,error?:string}
     */
    private function validatePath(string $path, ?array $default): array
    {
        $pathString = (string)preg_replace(['/^[\'"]+/', '/[\'"]+$/'], '', $path);
        $segments = array_map(static fn($s) => $s[0], Theme::parsePath($pathString));
        $value = $this->theme->lookupSegments($segments);

        if (Theme::isMissing($value) && $default !== null) {
            $value = $default;
        }
        if (Theme::isMissing($value)) {
            return ['valid' => false, 'error' => $this->missingError($pathString, $segments)];
        }
        if (!(is_string($value) || is_int($value) || is_float($value) || (is_array($value) && array_is_list($value)))) {
            $error = "'$pathString' was found but does not resolve to a string.";
            if (is_array($value)) {
                $valid = [];
                foreach (array_keys($value) as $k) {
                    if ($this->validatePath(self::pathToString(array_merge($segments, [(string)$k])), null)['valid']) {
                        $valid[] = (string)$k;
                    }
                }
                if ($valid !== []) {
                    $error .= " Did you mean something like '" . self::pathToString(array_merge($segments, [$valid[0]])) . "'?";
                }
            }
            return ['valid' => false, 'error' => $error];
        }
        return ['valid' => true, 'value' => $this->transform($segments[0] ?? '', $value)];
    }

    /**
     * @param list<string> $segments
     */
    private function missingError(string $pathString, array $segments): string
    {
        $error = "'$pathString' does not exist in your theme config.";
        $parentSegments = array_slice($segments, 0, -1);
        $parent = $parentSegments === [] ? $this->topLevel() : $this->theme->lookupSegments($parentSegments);
        if (is_array($parent) && !array_is_list($parent)) {
            $valid = [];
            foreach (array_keys($parent) as $k) {
                if ($this->validatePath(self::pathToString(array_merge($parentSegments, [(string)$k])), null)['valid']) {
                    $valid[] = (string)$k;
                }
            }
            $suggestion = self::didYouMean((string)end($segments), $valid);
            if ($suggestion !== null) {
                $error .= " Did you mean '" . self::pathToString(array_merge($parentSegments, [$suggestion])) . "'?";
            } elseif ($valid !== []) {
                $error .= " '" . self::pathToString($parentSegments) . "' has the following valid keys: " . self::quoted($valid);
            }
            return $error;
        }
        // closest existing ancestor
        $parts = $segments;
        $closest = null;
        do {
            array_pop($parts);
            if ($parts !== [] && !Theme::isMissing($this->theme->lookupSegments($parts))) {
                $closest = $parts;
                break;
            }
        } while ($parts !== []);
        if ($closest !== null) {
            $cv = $this->theme->lookupSegments($closest);
            if (is_array($cv)) {
                return $error . " '" . self::pathToString($closest) . "' has the following keys: " . self::quoted(array_map('strval', array_keys($cv)));
            }
            return $error . " '" . self::pathToString($closest) . "' is not an object.";
        }
        return $error . ' Your theme has the following top-level keys: ' . self::quoted($this->theme->topLevelKeys());
    }

    /** @return array<string,true> */
    private function topLevel(): array
    {
        return array_fill_keys($this->theme->topLevelKeys(), true);
    }

    /** @param list<string> $items */
    private static function quoted(array $items): string
    {
        return implode(', ', array_map(static fn($k) => "'$k'", $items));
    }

    /** @param list<string> $path */
    private static function pathToString(array $path): string
    {
        $out = '';
        foreach ($path as $i => $cur) {
            if (strpos($cur, '.') !== false) {
                $out .= "[$cur]";
            } else {
                $out .= $i === 0 ? $cur : ".$cur";
            }
        }
        return $out;
    }

    /** Port of the didyoumean package (threshold 0.4, case-insensitive). */
    private static function didYouMean(string $str, array $list): ?string
    {
        if ($str === '') {
            return null;
        }
        $str = strtolower($str);
        $winning = min(0.4 * strlen($str), 20);
        $winner = null;
        foreach ($list as $candidate) {
            if ($candidate === '') {
                continue;
            }
            $val = levenshtein($str, strtolower($candidate));
            if ($val < $winning) {
                $winning = $val;
                $winner = $candidate;
            }
        }
        return $winner;
    }

    /**
     * Port of transformThemeValue() for the value kinds the theme can hold here.
     *
     * @param mixed $value
     * @return mixed
     */
    private function transform(string $section, $value)
    {
        if (in_array($section, ['fontSize', 'outline'], true)) {
            return is_array($value) ? $value[0] : $value;
        }
        if ($section === 'fontFamily') {
            $families = is_array($value) && isset($value[1]) && is_array($value[1]) && !array_is_list($value[1]) ? $value[0] : $value;
            return is_array($families) ? implode(', ', $families) : $families;
        }
        if (in_array($section, ['boxShadow', 'transitionProperty', 'transitionDuration', 'transitionDelay', 'transitionTimingFunction', 'backgroundImage', 'backgroundSize', 'backgroundColor', 'cursor', 'animation'], true)) {
            return is_array($value) ? implode(', ', $value) : $value;
        }
        if (in_array($section, ['gridTemplateColumns', 'gridTemplateRows', 'objectPosition'], true)) {
            return is_string($value) ? implode(' ', array_map('trim', Str::splitTop($value, ','))) : $value;
        }
        // arrays are stringified like JS (`[a, b]` => "a,b")
        return is_array($value) ? implode(',', array_map('strval', $value)) : $value;
    }
}
