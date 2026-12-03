<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V3\Engine;

use Hyva\TwPhp\CompileException;
use Hyva\TwPhp\V3\Config;
use Hyva\TwPhp\Css\AtRule;
use Hyva\TwPhp\V3\Css\CssInJs;
use Hyva\TwPhp\Css\Decl;
use Hyva\TwPhp\V3\Css\Functions;
use Hyva\TwPhp\Css\Node;
use Hyva\TwPhp\Css\Rule;
use Hyva\TwPhp\Util\Color;
use Hyva\TwPhp\Util\Prof;
use Hyva\TwPhp\Util\Str;
use Hyva\TwPhp\Util\Types;

/**
 * Resolves the utility part of a candidate (`-mt-4`, `bg-red-500/50`, `w-[calc(1px+2px)]`) to CSS rules.
 *
 * This is a port of Tailwind v3.4's resolveMatchedPlugins / resolveMatches (generateRules.js) and of the
 * value coercion in pluginUtils.js, including its ambiguity rules for arbitrary values.
 */
final class Matcher
{
    private Registry $reg;
    private Config $cfg;
    private Functions $functions;
    /** @var array<string,list<array<string,mixed>>> */
    private array $pluginCache = [];

    public function __construct(Registry $reg, Config $cfg, Functions $functions)
    {
        $this->reg = $reg;
        $this->cfg = $cfg;
        $this->functions = $functions;
    }

    /**
     * @return list<array{nodes:list<Node>,layer:int,order:int,group:?string,raw?:bool}>|null
     */
    public function resolve(string $cand, ?bool $prefixed = null): ?array
    {
        $this->mode = $prefixed;
        $lists = [];
        if (($p = $this->plugins($cand)) !== []) {
            $lists[] = [$p, 'DEFAULT'];
        }
        if ($prefixed !== true && $cand[0] === '[' && ($ap = $this->arbitraryProperty($cand)) !== null) {
            $lists[] = [[$ap], 'DEFAULT'];
        }
        $negative = false;
        $c = $cand;
        if ($c[0] === '-') {
            $negative = true;
            $c = (string) substr($c, 1);
        }
        if ($negative && ($p = $this->plugins($c)) !== []) {
            $lists[] = [$p, '-DEFAULT'];
        }
        if (Prof::$on) {
            Prof::start('m.permutations');
        }
        // no dash, slash or bracket: nothing to split into prefix + modifier
        foreach ((strpbrk($c, '-/[') === false ? [] : self::permutations($c)) as [$prefix, $modifier]) {
            if (($p = $this->plugins($prefix)) !== []) {
                $lists[] = [$p, $negative ? '-' . $modifier : $modifier];
            }
        }
        if (Prof::$on) {
            Prof::end('m.permutations');
        }

        $out = [];
        foreach ($lists as [$plugins, $modifier]) {
            if (Prof::$on) {
                Prof::start('m.evaluate');
            }
            foreach ($this->evaluate($plugins, $modifier, $cand) as $r) {
                $out[] = $r;
            }
            if (Prof::$on) {
                Prof::end('m.evaluate');
            }
        }
        return $out === [] ? null : $out;
    }

    /** @return iterable<array{0:string,1:string}> */
    private static function permutations(string $candidate): iterable
    {
        $lastIndex = PHP_INT_MAX;
        $n = strlen($candidate);
        while ($lastIndex >= 0) {
            $wasSlash = false;
            if ($lastIndex === PHP_INT_MAX && substr_compare($candidate, ']', -strlen(']')) === 0) {
                $bracket = strpos($candidate, '[');
                $before = $bracket === false || $bracket < 1 ? '' : $candidate[$bracket - 1];
                if ($before === '-') {
                    $dash = $bracket - 1;
                } elseif ($before === '/') {
                    $dash = $bracket - 1;
                    $wasSlash = true;
                } else {
                    $dash = -1;
                }
            } elseif ($lastIndex === PHP_INT_MAX && strpos($candidate, '/') !== false) {
                $dash = strrpos($candidate, '/');
                $wasSlash = true;
            } else {
                $dash = -1;
                for ($i = min($lastIndex, $n - 1); $i >= 0; $i--) {
                    if ($candidate[$i] === '-') {
                        $dash = $i;
                        break;
                    }
                }
            }
            if ($dash < 0) {
                break;
            }
            $prefix = (string) substr($candidate, 0, $dash);
            $modifier = (string) substr($candidate, $wasSlash ? $dash : $dash + 1);
            $lastIndex = $dash - 1;
            if ($prefix === '' || $modifier === '/') {
                continue;
            }
            yield [$prefix, $modifier];
        }
    }

    /**
     * Static + matchUtilities plugins registered for an identifier, in registration order.
     *
     * @return list<array<string,mixed>>
     */
    private ?bool $mode = null;

    private function plugins(string $id): array
    {
        $ck = $id . ($this->mode === null ? '' : ($this->mode ? "\0p" : "\0u"));
        if (isset($this->pluginCache[$ck])) {
            return $this->pluginCache[$ck];
        }
        $list = [];
        // respectPrefix: `true` entries are only reachable through the prefix, `false` ones never use it
        $ok = fn(array $def): bool => $this->mode === null || ($def['respectPrefix'] ?? true) === $this->mode;
        foreach ($this->reg->statics[$id] ?? [] as $def) {
            if ($ok($def)) {
                $list[] = ['kind' => 'static', 'name' => $id] + $def;
            }
        }
        foreach ($this->reg->matches[$id] ?? [] as $def) {
            if ($ok($def)) {
                $list[] = ['kind' => 'match', 'id' => $id] + $def;
            }
        }
        if (count($list) > 1) {
            usort($list, static fn($a, $b) => $a['order'] <=> $b['order']);
        }
        return $this->pluginCache[$ck] = $list;
    }

    /**
     * @param list<array<string,mixed>> $plugins
     * @return list<array{nodes:list<Node>,layer:int,order:int,group:?string}>
     */
    private function evaluate(array $plugins, string $modifier, string $cand): array
    {
        $isOnly = count($plugins) === 1;
        $matches = [];
        foreach ($plugins as $plugin) {
            $nodes = null;
            $all = null;
            $raw = false;
            if ($plugin['kind'] === 'match') {
                if (Prof::$on) {
                    Prof::start('m.wrapped');
                }
                $css = $this->wrapped($plugin, $modifier, $isOnly);
                if (Prof::$on) {
                    Prof::end('m.wrapped');
                }
                if ($css !== null) {
                    if (Prof::$on) {
                        Prof::start('m.toNodes');
                    }
                    $nodes = CssInJs::toNodes($css, '%C%');
                    if (Prof::$on) {
                        Prof::end('m.toNodes');
                    }
                }
            } elseif ($plugin['kind'] === 'arb') {
                $nodes = $plugin['nodes'];
            } elseif ($modifier === 'DEFAULT') {
                $sname = (!empty($plugin['prefixed']) ? $this->cfg->prefix : '') . ($plugin['name'] ?? $cand);
                if (Prof::$on) {
                    Prof::start('m.static');
                }
                $nodes = $this->staticNodes($plugin['nodes'], $sname);
                $all = $this->staticNodes($plugin['nodes'], $sname, true);
                if (Prof::$on) {
                    Prof::end('m.static');
                }
            } elseif ($modifier === '-DEFAULT') {
                // `-absolute` matches the static `.absolute`: Tailwind emits it as-is (its class isn't the
                // candidate), and drops it whenever variants are involved.
                $nodes = array_map(static fn(Node $n) => clone $n, $plugin['nodes']);
                $raw = true;
            }
            if ($nodes === null || $nodes === []) {
                continue;
            }
            $matches[] = ['plugin' => $plugin, 'nodes' => $nodes, 'all' => $all, 'raw' => $raw, 'types' => null];
        }
        if ($matches === []) {
            return [];
        }

        $arbitrary = $modifier !== '' && $modifier[0] === '[' && substr_compare($modifier, ']', -strlen(']')) === 0;
        if ($arbitrary) {
            if (count($matches) > 1) {
                // the types every plugin can resolve the value as (only needed to settle ambiguities)
                foreach ($matches as $i => $m) {
                    $matches[$i]['types'] = $m['plugin']['kind'] === 'match'
                        ? array_map(static fn($t) => $t[1], $this->matchingTypes($m['plugin'], $modifier)) : [];
                }
                $withAny = [];
                $withoutAny = [];
                foreach ($matches as $m) {
                    $hasAny = false;
                    foreach ($m['plugin']['types'] ?? [] as $t) {
                        if ($t['type'] === 'any') {
                            $hasAny = true;
                        }
                    }
                    if ($hasAny) {
                        $withAny[] = $m;
                    } else {
                        $withoutAny[] = $m;
                    }
                }
                $fallback = $this->findFallback($withoutAny) ?? $this->findFallback($withAny);
                if ($fallback === null) {
                    return []; // ambiguous: Tailwind warns and drops the class
                }
                $matches = [$fallback];
            }
            $matches = array_values(array_filter($matches, fn($m) => $this->parsable($m['nodes'])));
        }

        $out = [];
        foreach ($matches as $m) {
            if ($m['plugin']['kind'] === 'match' && !$this->safe($m['nodes'])) {
                continue;
            }
            if (Prof::$on) {
                Prof::start('m.theme');
            }
            $nodes = $this->resolveTheme($m['nodes'], $cand);
            if (Prof::$on) {
                Prof::end('m.theme');
            }
            if ($nodes === null) {
                continue;
            }
            $all = $m['all'] === null ? null : $this->resolveTheme($m['all'], $cand);
            $out[] = ['nodes' => $nodes, 'all' => $all, 'layer' => $m['plugin']['layer'], 'order' => $m['plugin']['order'], 'group' => $m['plugin']['group'] ?? null, 'raw' => $m['raw'], 'respectImportant' => $m['plugin']['respectImportant'] ?? null, 'property' => $m['plugin']['property'] ?? null, 'sid' => $m['plugin']['kind'] === 'static' && isset($m['plugin']['nid']) ? 'n' . $m['plugin']['nid'] : null];
        }
        return $out;
    }

    /** @param list<array<string,mixed>> $matches */
    private function findFallback(array $matches): ?array
    {
        if (count($matches) === 1) {
            return $matches[0];
        }
        foreach ($matches as $m) {
            if (!$this->parsable($m['nodes'])) {
                continue;
            }
            foreach ($m['plugin']['types'] ?? [] as $t) {
                if (!empty($t['prefer']) && in_array($t['type'], $m['types'], true)) {
                    return $m;
                }
            }
        }
        return null;
    }

    // ------------------------------------------------------------------ the `wrapped` plugin function

    /** @return array<mixed>|null css for the rule, or null when the plugin doesn't match */
    private function wrapped(array $def, string $modifier, bool $isOnly): ?array
    {
        [$value, $coercedType, $utilityModifier] = $this->coerceValue($def, $modifier);
        if ($value === null) {
            return null;
        }
        $has = false;
        foreach ($def['types'] as $t) {
            if ($t['type'] === $coercedType) {
                $has = true;
            }
        }
        if (!$has && !$isOnly) {
            return null;
        }
        if (is_string($value) && !self::syntacticallyValid($value)) {
            return null;
        }
        $css = ($def['fn'])($value, ['modifier' => $utilityModifier, 'type' => $coercedType, 'arbitrary' => $modifier !== '' && $modifier[0] === '[']);
        return is_array($css) && $css !== [] ? $css : null;
    }

    /**
     * Port of coerceValue().
     *
     * @return array{0:mixed,1:?string,2:?string} [value, type, utilityModifier]
     */
    private function coerceValue(array $def, string $modifier): array
    {
        $values = $def['values'];
        if (array_key_exists($modifier, $values)) {
            foreach ($def['types'] as $t) {
                $r = $this->typeValue($t['type'], $modifier, $def);
                if ($r !== null) {
                    return [$r, $t['type'], null];
                }
            }
        }
        if (self::isArbitrary($modifier)) {
            $arb = (string) substr($modifier, 1, -1);
            $explicit = null;
            $value = $arb;
            $idx = strpos($arb, ':');
            if ($idx !== false) {
                $explicit = (string) substr($arb, 0, $idx);
                $value = (string) substr($arb, $idx + 1);
                if (!preg_match('/^[\w-]+$/', $explicit)) {
                    $value = $arb;
                } elseif (!in_array($explicit, Types::SUPPORTED, true)) {
                    return [null, null, null];
                }
            }
            if ($value !== '' && $explicit !== null && in_array($explicit, Types::SUPPORTED, true)) {
                return [$this->asValue('[' . $value . ']', $def, null), $explicit, null];
            }
        }
        foreach ($this->matchingTypes($def, $modifier) as $m) {
            return $m;
        }
        return [null, null, null];
    }

    /**
     * Port of getMatchingTypes(): every type that can resolve the value.
     *
     * @return list<array{0:mixed,1:string,2:?string}>
     */
    private function matchingTypes(array $def, string $rawModifier): array
    {
        $options = $def['modifiers'];
        [$modifier, $utility] = self::splitUtilityModifier($rawModifier);
        $canUse = $options !== null && ($options === 'any' || (is_array($options)
            && ($utility !== null && (self::isArbitrary($utility) || array_key_exists($utility, $options)))));
        if (!$canUse) {
            $modifier = $rawModifier;
            $utility = null;
        }
        if ($utility !== null && $modifier === '') {
            $modifier = 'DEFAULT';
        }
        if ($utility !== null && is_array($options)) {
            if (array_key_exists($utility, $options)) {
                $utility = (string)$options[$utility];
            } elseif (self::isArbitrary($utility)) {
                $utility = Str::normalize((string) substr($utility, 1, -1));
            }
        }
        $out = [];
        foreach ($def['types'] as $t) {
            $r = $this->typeValue($t['type'], $modifier, $def);
            if ($r !== null) {
                $out[] = [$r, $t['type'], $utility];
            }
        }
        return $out;
    }

    /**
     * @return mixed
     */
    private function typeValue(string $type, string $modifier, array $def)
    {
        switch ($type) {
            case 'any':
                return $this->asValue($modifier, $def, null);
            case 'color':
                return $this->asColor($modifier, $def);
            case 'lookup':
                return $def['values'][$modifier] ?? null;
            default:
                return $this->asValue($modifier, $def, $type);
        }
    }

    /** @param string|null $validate type name to validate arbitrary values against
     * @return mixed */
    private function asValue(string $modifier, array $def, ?string $validate)
    {
        $values = $def['values'];
        if (array_key_exists($modifier, $values)) {
            return $values[$modifier];
        }
        if ($def['negative'] && strncmp($modifier, '-', strlen('-')) === 0) {
            return $this->asNegativeValue((string) substr($modifier, 1), $values, $validate);
        }
        return $this->resolveArbitrary($modifier, $validate);
    }

    /**
     * @return mixed
     */
    private function asNegativeValue(string $modifier, array $values, ?string $validate)
    {
        if (array_key_exists($modifier, $values)) {
            $v = $values[$modifier];
            return is_array($v) ? null : Str::negate((string)$v);
        }
        if (self::isArbitrary($modifier)) {
            $resolved = $this->resolveArbitrary($modifier, $validate);
            return $resolved === null ? null : Str::negate($resolved);
        }
        return null;
    }

    private function resolveArbitrary(string $modifier, ?string $validate): ?string
    {
        if (!self::isArbitrary($modifier)) {
            return null;
        }
        $value = (string) substr($modifier, 1, -1);
        if ($validate !== null && !Types::validate($validate, $value)) {
            return null;
        }
        return Str::normalize($value);
    }

    /** Port of asColor(): the returned colour already has any `/alpha` modifier applied.
     * @return mixed */
    private function asColor(string $modifier, array $def)
    {
        $values = $def['values'];
        if (array_key_exists($modifier, $values)) {
            return $values[$modifier];
        }
        [$color, $alpha] = self::splitUtilityModifier($modifier);
        if ($alpha !== null) {
            $normalized = $values[$color] ?? (self::isArbitrary($color) ? (string) substr($color, 1, -1) : null);
            if ($normalized === null || is_array($normalized)) {
                return null;
            }
            if (self::isArbitrary($alpha)) {
                return Color::withAlphaValue((string)$normalized, Str::normalize((string) substr($alpha, 1, -1)));
            }
            $opacity = (array)$this->cfg->theme->get('opacity', []);
            if (!array_key_exists($alpha, $opacity)) {
                return null;
            }
            return Color::withAlphaValue((string)$normalized, (string)$opacity[$alpha]);
        }
        return $this->asValue($modifier, $def, 'color');
    }

    private static function isArbitrary(string $s): bool
    {
        return strncmp($s, '[', strlen('[')) === 0 && substr_compare($s, ']', -strlen(']')) === 0;
    }

    /** @return array{0:string,1:?string} [value, modifier] */
    public static function splitUtilityModifier(string $modifier): array
    {
        $slash = strrpos($modifier, '/');
        if ($slash === false) {
            return [$modifier, null];
        }
        $arbStart = strrpos((string) substr($modifier, 0, $slash + 1), '[');
        $arbEnd = strpos($modifier, ']', $slash);
        $nextToArbitrary = ($modifier[$slash - 1] ?? '') === ']' || ($modifier[$slash + 1] ?? '') === '[';
        if (!$nextToArbitrary && $arbStart !== false && $arbEnd !== false && $arbStart < $slash && $slash < $arbEnd) {
            $prev = strrpos((string) substr($modifier, 0, $arbStart + 1), '/');
            $slash = $prev === false ? -1 : $prev;
        }
        if ($slash === -1 || $slash === strlen($modifier) - 1) {
            return [$modifier, null];
        }
        if (self::isArbitrary($modifier) && strpos($modifier, ']/[') === false) {
            return [$modifier, null];
        }
        return [(string) substr($modifier, 0, $slash), (string) substr($modifier, $slash + 1)];
    }

    // ------------------------------------------------------------------ validity helpers

    /** Port of isSyntacticallyValidPropertyValue(). */
    public static function syntacticallyValid(string $value): bool
    {
        $stack = [];
        $inQuotes = false;
        $n = strlen($value);
        for ($i = 0; $i < $n; $i++) {
            $c = $value[$i];
            $prev = $i > 0 ? $value[$i - 1] : '';
            if ($c === ':' && !$inQuotes && $stack === []) {
                return false;
            }
            if (($c === '"' || $c === "'" || $c === '`') && $prev !== '\\') {
                $inQuotes = !$inQuotes;
            }
            if ($inQuotes || $prev === '\\') {
                continue;
            }
            if ($c === '{' || $c === '[' || $c === '(') {
                $stack[] = $c;
            } elseif ($c === '}' || $c === ']' || $c === ')') {
                $open = array_pop($stack);
                if ($open === null || $open !== ['}' => '{', ']' => '[', ')' => '('][$c]) {
                    return false;
                }
            }
        }
        return $stack === [];
    }

    /** @param list<Node> $nodes */
    private function safe(array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n instanceof Decl) {
                if (\Hyva\TwPhp\Util\CssSafety::isUnsafeProperty($n->prop) || self::unsafeValue($n->value)) {
                    return false;
                }
            } elseif ($n instanceof Rule) {
                if (self::unsafeValue($n->selector) || !$this->safe($n->nodes)) {
                    return false;
                }
            } elseif ($n instanceof AtRule && ($n->nodes !== null && !$this->safe($n->nodes) || self::unsafeValue($n->params))) {
                return false;
            }
        }
        return true;
    }

    /** @param list<Node> $nodes */
    private function parsable(array $nodes): bool
    {
        foreach ($nodes as $n) {
            if ($n instanceof Decl) {
                if (!self::parsableDecl($n->prop, $n->value)) {
                    return false;
                }
            } elseif (($n instanceof Rule || $n instanceof AtRule) && $n->nodes !== null && !$this->parsable($n->nodes)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Values that could run script or load active content are never generated, whatever the class name
     * says (classes can come from untrusted content): HTML breakers, legacy script hooks, remote imports,
     * dangerous url() schemes and control characters.
     */
    public static function unsafeValue(string $v): bool
    {
        return \Hyva\TwPhp\Util\CssSafety::isUnsafe($v);
    }

    private static function parsableDecl(string $prop, string $value): bool
    {
        if (\Hyva\TwPhp\Util\CssSafety::isUnsafeProperty($prop) || self::unsafeValue($value)) {
            return false;
        }
        // `[https://example.com]` must not be treated as a custom property
        if (strpos($prop . ':' . $value, '://') !== false && preg_match('~^[a-zA-Z][a-zA-Z0-9+.-]*://[^/?#\s]+~', $prop . ':' . $value)) {
            return false;
        }
        // roughly "does postcss parse `a{prop:value}`": balanced quotes/brackets, no top-level `;` or `}`
        $depth = 0;
        $quote = '';
        $n = strlen($value);
        for ($i = 0; $i < $n; $i++) {
            $c = $value[$i];
            if ($c === '\\') {
                $i++;
                continue;
            }
            if ($quote !== '') {
                if ($c === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($c === '"' || $c === "'") {
                $quote = $c;
            } elseif ($c === '(' || $c === '[' || $c === '{') {
                $depth++;
            } elseif ($c === '}') {
                if (--$depth < 0) {
                    return false;
                }
            } elseif ($c === '(' || $c === '[') {
                $depth++;
            } elseif ($c === ')' || $c === ']') {
                if (--$depth < 0) {
                    return false;
                }
            } elseif ($c === ';' && $depth === 0) {
                // `a{color:red;}` parses: what follows a top-level `;` must be blank, more `;`, or a nested block
                // (a declaration cannot follow: the value has no top-level `:`, see syntacticallyValid)
                $tail = trim((string) substr($value, $i + 1), " \t\r\n\f;");
                if ($tail !== '' && strpos($tail, '{') === false) {
                    return false;
                }
            }
        }
        if ($depth !== 0 || $quote !== '') {
            return false;
        }
        // `{...}` inside a value is a nested block to postcss: it must be empty or hold declarations.
        $v = $value;
        while (strpos($v, '{') !== false) {
            $before = $v;
            $v = (string)preg_replace_callback('/\{([^{}]*)\}/', static function (array $m) use (&$bad): string {
                if (trim($m[1]) !== '' && strpos($m[1], ':') === false) {
                    $bad = true;
                }
                return '';
            }, $v);
            if ($v === $before) {
                break;
            }
        }
        return empty($bad);
    }

    /**
     * Resolve `theme(...)` left inside generated declarations (after negation, like Tailwind does).
     *
     * @param list<Node> $nodes
     * @return list<Node>|null null when a theme() path doesn't exist
     */
    private function resolveTheme(array $nodes, string $cand = ''): ?array
    {
        $found = false;
        $walk = static function (array $list) use (&$walk, &$found): void {
            foreach ($list as $n) {
                if ($n instanceof Decl) {
                    if (strpos($n->value, 'theme(') !== false || strpos($n->value, 'screen(') !== false) {
                        $found = true;
                    }
                } elseif (($n instanceof Rule || $n instanceof AtRule) && $n->nodes !== null) {
                    $walk($n->nodes);
                }
            }
        };
        $walk($nodes);
        if (!$found) {
            return $nodes;
        }
        try {
            $this->functions->process($nodes);
        } catch (CompileException $exception) {
            $this->cfg->warn('invalid-theme-key-in-class', ["The utility `$cand` contains an invalid theme value and was not generated."]);
            return null;
        }
        return $nodes;
    }

    // ------------------------------------------------------------------ static + arbitrary-property plugins

    /**
     * Clone a static utility's rules, turning its class into the candidate placeholder and dropping the
     * selectors that don't contain the class (Tailwind's eliminateIrrelevantSelectors).
     *
     * @param list<Node> $defNodes
     * @return list<Node>
     */
    private function staticNodes(array $defNodes, string $name, bool $keepAll = false): array
    {
        $re = '/\.' . preg_quote(Str::escapeClass($name), '/') . '(?![\w-])/';
        $out = [];
        foreach ($defNodes as $n) {
            $c = clone $n;
            if (self::replaceClass($c, $re, $keepAll)) {
                $out[] = $c;
            }
        }
        return $out;
    }

    /** @return bool false when nothing relevant is left in the node */
    private static function replaceClass(Node $n, string $re, bool $keepAll = false): bool
    {
        if ($n instanceof Rule) {
            $keep = [];
            $any = false;
            foreach (Str::splitTop($n->selector, ',') as $part) {
                $replaced = preg_replace($re, '%C%', trim($part), -1, $count);
                if ($count > 0) {
                    $keep[] = $replaced;
                    $any = true;
                } elseif ($keepAll) {
                    $keep[] = trim($part);
                }
            }
            if (!$any) {
                return false;
            }
            $n->selector = implode(', ', $keep);
            return true;
        }
        if ($n instanceof AtRule && $n->nodes !== null && strpos($n->name, 'keyframes') === false) {
            $kids = [];
            $any = false;
            foreach ($n->nodes as $c) {
                if (self::replaceClass($c, $re, $keepAll)) {
                    $kids[] = $c;
                    $any = true;
                } elseif ($keepAll) {
                    $kids[] = $c; // untouched sibling inside the same at-rule
                }
            }
            $n->nodes = $kids;
            return $any;
        }
        return true;
    }

    /** @return array<string,mixed>|null */
    private function arbitraryProperty(string $cand): ?array
    {
        if (!preg_match('/^\[([a-zA-Z0-9_-]+):(\S+)\]$/', $cand, $m)) {
            return null;
        }
        [, $prop, $value] = $m;
        if (!preg_match('/^[a-z_-]/', $prop) || !self::syntacticallyValid($value)) {
            return null;
        }
        $normalized = Str::normalize($value, true, $prop);
        if (!self::parsableDecl($prop, $normalized)) {
            return null;
        }
        return [
            'kind' => 'arb',
            'nodes' => [new Rule('%C%', [new Decl($prop, $normalized)])],
            'layer' => Registry::UTILITIES,
            'order' => Registry::ARBITRARY_ORDER,
            'group' => null,
            'types' => [],
            'property' => $cand,
        ];
    }
}
