<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

use Hyva\TwPhp\V4\Ast\AtRule;
use Hyva\TwPhp\V4\Utils\Escape;

/** Port of theme.ts: the CSS variables declared in `@theme` and how utilities look them up. */
final class Theme
{
    /** Key standing for JavaScript's `null` key in {@see namespace()} (real keys are never empty). */
    public const NULL_KEY = '';

    private const IGNORED = [
        '--font' => ['--font-weight', '--font-size'],
        '--inset' => ['--inset-shadow', '--inset-ring'],
        '--text' => ['--text-color', '--text-decoration-color', '--text-decoration-thickness', '--text-indent', '--text-shadow', '--text-underline-offset'],
        '--grid-column' => ['--grid-column-start', '--grid-column-end'],
        '--grid-row' => ['--grid-row-start', '--grid-row-end'],
    ];

    /** @var string|null */
    public $prefix = null;
    /** @var array<string,ThemeEntry> */
    private $values;
    /** @var list<AtRule> */
    private $keyframes;

    /**
     * @param array<string,ThemeEntry> $values
     * @param list<AtRule> $keyframes
     */
    public function __construct(array $values = [], array $keyframes = [])
    {
        $this->values = $values;
        $this->keyframes = $keyframes;
    }

    private static function isIgnoredThemeKey(string $themeKey, string $namespace): bool
    {
        foreach (self::IGNORED[$namespace] ?? [] as $ignored) {
            if ($themeKey === $ignored || strncmp($themeKey, $ignored . '-', strlen($ignored) + 1) === 0) {
                return true;
            }
        }
        return false;
    }

    public function size(): int
    {
        return count($this->values);
    }

    /** @param array<mixed>|null $src */
    public function add(string $key, string $value, int $options = ThemeOptions::NONE, ?array $src = null): void
    {
        if (substr($key, -2) === '-*') {
            if ($value !== 'initial') {
                throw new \Exception("Invalid theme value `$value` for namespace `$key`");
            }
            if ($key === '--*') {
                $this->values = [];
            } else {
                // `--${key}-*: initial;` should clear _all_ theme values
                $this->clearNamespace(substr($key, 0, -2), ThemeOptions::NONE);
            }
        }

        if ($options & ThemeOptions::DEFAULT) {
            $existing = $this->values[$key] ?? null;
            if ($existing !== null && !($existing->options & ThemeOptions::DEFAULT)) {
                return;
            }
        }

        if ($value === 'initial') {
            unset($this->values[$key]);
        } else {
            $this->values[$key] = new ThemeEntry($value, $options, $src);
        }
    }

    /**
     * @param iterable<string> $themeKeys
     * @return list<string>
     */
    public function keysInNamespaces(iterable $themeKeys): array
    {
        $keys = [];
        foreach ($themeKeys as $namespace) {
            $prefix = $namespace . '-';
            $plen = strlen($prefix);
            foreach ($this->values as $key => $_) {
                $key = (string) $key;
                if (strncmp($key, $prefix, $plen) !== 0) {
                    continue;
                }
                if (strpos($key, '--', 2) !== false) {
                    continue;
                }
                if (self::isIgnoredThemeKey($key, $namespace)) {
                    continue;
                }
                $keys[] = substr($key, $plen);
            }
        }
        return $keys;
    }

    /** @param list<string> $themeKeys */
    public function get(array $themeKeys): ?string
    {
        foreach ($themeKeys as $key) {
            if (isset($this->values[$key])) {
                return $this->values[$key]->value;
            }
        }
        return null;
    }

    public function hasDefault(string $key): bool
    {
        return ($this->getOptions($key) & ThemeOptions::DEFAULT) === ThemeOptions::DEFAULT;
    }

    public function getOptions(string $key): int
    {
        $key = Escape::unescape($this->unprefixKey($key));
        return isset($this->values[$key]) ? $this->values[$key]->options : ThemeOptions::NONE;
    }

    /** @return array<string,ThemeEntry> entries with the theme prefix applied to the keys */
    public function entries(): array
    {
        if ($this->prefix === null || $this->prefix === '') {
            return $this->values;
        }
        $out = [];
        foreach ($this->values as $key => $entry) {
            $out[$this->prefixKey((string) $key)] = $entry;
        }
        return $out;
    }

    public function prefixKey(string $key): string
    {
        if ($this->prefix === null || $this->prefix === '') {
            return $key;
        }
        return '--' . $this->prefix . '-' . substr($key, 2);
    }

    private function unprefixKey(string $key): string
    {
        if ($this->prefix === null || $this->prefix === '') {
            return $key;
        }
        return '--' . substr($key, 3 + strlen($this->prefix));
    }

    public function clearNamespace(string $namespace, int $clearOptions): void
    {
        $ignored = self::IGNORED[$namespace] ?? [];
        foreach (array_keys($this->values) as $key) {
            $key = (string) $key;
            if (strncmp($key, $namespace, strlen($namespace)) !== 0) {
                continue;
            }
            if ($clearOptions !== ThemeOptions::NONE) {
                $options = $this->getOptions($key);
                if (($options & $clearOptions) !== $clearOptions) {
                    continue;
                }
            }
            foreach ($ignored as $ignoredNamespace) {
                if (strncmp($key, $ignoredNamespace, strlen($ignoredNamespace)) === 0) {
                    continue 2;
                }
            }
            unset($this->values[$key]);
        }
    }

    /** @param list<string> $themeKeys */
    private function resolveKey(?string $candidateValue, array $themeKeys): ?string
    {
        foreach ($themeKeys as $namespace) {
            $themeKey = $candidateValue !== null ? $namespace . '-' . $candidateValue : $namespace;

            if (!isset($this->values[$themeKey])) {
                // the exact key is missing: a key containing a dot may have been registered with an underscore
                if ($candidateValue !== null && strpos($candidateValue, '.') !== false) {
                    $themeKey = $namespace . '-' . str_replace('.', '_', $candidateValue);
                    if (!isset($this->values[$themeKey])) {
                        continue;
                    }
                } else {
                    continue;
                }
            }

            if (self::isIgnoredThemeKey($themeKey, $namespace)) {
                continue;
            }

            return $themeKey;
        }
        return null;
    }

    private function var(string $themeKey): ?string
    {
        $value = $this->values[$themeKey] ?? null;
        if ($value === null) {
            return null;
        }
        // @theme blocks in reference mode do not emit the variables: keep the value as a fallback
        $fallback = null;
        if ($value->options & ThemeOptions::REFERENCE) {
            $fallback = $value->value;
        }
        return 'var(' . Escape::escape($this->prefixKey($themeKey)) . ($fallback !== null && $fallback !== '' ? ', ' . $fallback : '') . ')';
    }

    public function markUsedVariable(string $themeKey): bool
    {
        $key = Escape::unescape($this->unprefixKey($themeKey));
        $value = $this->values[$key] ?? null;
        if ($value === null) {
            return false;
        }
        $isUsed = $value->options & ThemeOptions::USED;
        $value->options |= ThemeOptions::USED;
        return !$isUsed;
    }

    /** @param list<string> $themeKeys */
    public function resolve(?string $candidateValue, array $themeKeys, int $options = ThemeOptions::NONE): ?string
    {
        $themeKey = $this->resolveKey($candidateValue, $themeKeys);
        if ($themeKey === null) {
            return null;
        }
        $value = $this->values[$themeKey];
        if (($options | $value->options) & ThemeOptions::INLINE) {
            return $value->value;
        }
        return $this->var($themeKey);
    }

    /** @param list<string> $themeKeys */
    public function resolveValue(?string $candidateValue, array $themeKeys): ?string
    {
        $themeKey = $this->resolveKey($candidateValue, $themeKeys);
        if ($themeKey === null) {
            return null;
        }
        return $this->values[$themeKey]->value;
    }

    /**
     * @param list<string> $themeKeys
     * @param list<string> $nestedKeys
     * @return array{0:string,1:array<string,string>}|null
     */
    public function resolveWith(string $candidateValue, array $themeKeys, array $nestedKeys = []): ?array
    {
        $themeKey = $this->resolveKey($candidateValue, $themeKeys);
        if ($themeKey === null) {
            return null;
        }
        $extra = [];
        foreach ($nestedKeys as $name) {
            $nestedKey = $themeKey . $name;
            $nested = $this->values[$nestedKey] ?? null;
            if ($nested === null) {
                continue;
            }
            $extra[$name] = ($nested->options & ThemeOptions::INLINE) ? $nested->value : $this->var($nestedKey);
        }
        $value = $this->values[$themeKey];
        if ($value->options & ThemeOptions::INLINE) {
            return [$value->value, $extra];
        }
        return [$this->var($themeKey), $extra];
    }

    /** @return array<string,string> keys are the part after the namespace (NULL_KEY for the namespace itself) */
    public function namespace(string $namespace): array
    {
        $values = [];
        $prefix = $namespace . '-';
        foreach ($this->values as $key => $value) {
            $key = (string) $key;
            if ($key === $namespace) {
                $values[self::NULL_KEY] = $value->value;
            } elseif (strncmp($key, $prefix . '-', strlen($prefix) + 1) === 0) {
                // keep the `--` of sub-variables, e.g. `--font-size-sm--line-height`
                $values[substr($key, strlen($namespace))] = $value->value;
            } elseif (strncmp($key, $prefix, strlen($prefix)) === 0) {
                $values[substr($key, strlen($prefix))] = $value->value;
            }
        }
        return $values;
    }

    public function addKeyframes(AtRule $value): void
    {
        foreach ($this->keyframes as $k) {
            if ($k === $value) {
                return;
            }
        }
        $this->keyframes[] = $value;
    }

    /** @return list<AtRule> */
    public function getKeyframes(): array
    {
        return $this->keyframes;
    }
}
