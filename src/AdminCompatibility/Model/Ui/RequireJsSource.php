<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Ui;

/**
 * Reads the declarations Magento modules make in requirejs-config.js without executing them.
 */
class RequireJsSource
{
    private const OPAQUE = "\0opaque\0";

    /**
     * @return array{mixins: array<string, string[]>, map: array<string, string>}|null
     *         null when the file changes modules in a way this reader cannot follow
     */
    public function config(string $source): ?array
    {
        $tokens = $this->tokens($source);
        $declared = count(array_filter($tokens, static fn (array $token): bool =>
            $token[0] !== 'punctuation' && $token[1] === 'mixins'));
        try {
            $config = $this->literal($tokens);
        } catch (\UnexpectedValueException) {
            return $declared || $this->mentions($tokens, 'map') ? null : ['mixins' => [], 'map' => []];
        }

        $mixins = [];
        $found = $config['config']['mixins'] ?? [];
        if (!is_array($found) || $declared > (int) isset($config['config']['mixins'])) {
            return null;
        }
        foreach ($found as $target => $entries) {
            if (!is_array($entries)) {
                return null;
            }
            foreach ($entries as $mixin => $enabled) {
                if ($enabled === self::OPAQUE) {
                    return null;
                }
                if ($enabled) {
                    $mixins[(string) $target][] = (string) $mixin;
                }
            }
        }

        $map = [];
        foreach (is_array($config['map'] ?? null) ? $config['map'] : [] as $aliases) {
            foreach (is_array($aliases) ? $aliases : [] as $alias => $module) {
                if (is_string($module) && $module !== self::OPAQUE) {
                    $map[(string) $alias] = $module;
                }
            }
        }
        return ['mixins' => $mixins, 'map' => $map];
    }

    /**
     * True when a validator mixin only registers rules under names Magento does not ship.
     * A field has to name a rule before it runs, and an unknown rule name already keeps a form on Magento.
     */
    public function addsOnlyNewRules(string $source, array $stockRules): bool
    {
        $names = [];
        $calls = 0;
        $tokens = $this->tokens($source);
        foreach ($tokens as $index => [$type, $value]) {
            if ($type !== 'word') {
                continue;
            }
            $member = substr($value, (int) strrpos('.' . $value, '.'));
            if (in_array($member, ['_super', 'wrap', 'wrapper', 'extend', 'prototype', 'getRule', 'getRules'], true)
                || (in_array($member, ['validate', 'addRule'], true) && ($tokens[$index + 1][1] ?? '') === '=')
            ) {
                return false;
            }
            if ($member !== 'addRule' || ($tokens[$index + 1][1] ?? '') !== '(') {
                continue;
            }
            $calls++;
            if (($tokens[$index + 2][0] ?? '') !== 'string') {
                return false;
            }
            $names[] = $tokens[$index + 2][1];
        }
        return $calls > 0 && !array_intersect($names, $stockRules);
    }

    /** @return string[] rule names declared in Magento_Ui/js/lib/validation/rules.js */
    public function ruleNames(string $source): array
    {
        preg_match_all('/^\s*[\'"]([\w-]+)[\'"]\s*:\s*\[/m', $source, $matches);
        return $matches[1];
    }

    private function literal(array $tokens): array
    {
        foreach ($tokens as $index => [$type, $value]) {
            if ($type === 'word' && $value === 'config' && ($tokens[$index + 1] ?? null) === ['punctuation', '=']
                && ($tokens[$index + 2] ?? null) === ['punctuation', '{']
            ) {
                $start = $index + 2;
                $config = $this->value($tokens, $start);
                if (is_array($config)) {
                    return $config;
                }
            }
        }
        throw new \UnexpectedValueException('No config literal.');
    }

    private function value(array $tokens, int &$index): mixed
    {
        [$type, $value] = $tokens[$index] ?? throw new \UnexpectedValueException('Unexpected end.');
        if ($type === 'punctuation' && $value === '{') {
            $index++;
            $object = [];
            while (($tokens[$index] ?? null) !== ['punctuation', '}']) {
                [$keyType, $key] = $tokens[$index] ?? throw new \UnexpectedValueException('Unclosed object.');
                if (!in_array($keyType, ['string', 'word'], true) || ($tokens[$index + 1] ?? null) !== ['punctuation', ':']) {
                    throw new \UnexpectedValueException('Unsupported key.');
                }
                $index += 2;
                $object[$key] = $this->value($tokens, $index);
                if (($tokens[$index] ?? null) === ['punctuation', ',']) {
                    $index++;
                }
            }
            $index++;
            return $object;
        }
        if ($type === 'punctuation' && $value === '[') {
            $index++;
            $list = [];
            while (($tokens[$index] ?? null) !== ['punctuation', ']']) {
                if (!isset($tokens[$index])) {
                    throw new \UnexpectedValueException('Unclosed array.');
                }
                $list[] = $this->value($tokens, $index);
                if (($tokens[$index] ?? null) === ['punctuation', ',']) {
                    $index++;
                }
            }
            $index++;
            return $list;
        }

        $next = $tokens[$index + 1] ?? ['punctuation', '}'];
        $ends = $next[0] === 'punctuation' && in_array($next[1], [',', '}', ']'], true);
        if ($ends && $type === 'string') {
            $index++;
            return $value;
        }
        if ($ends && $type === 'word' && (is_numeric($value) || in_array($value, ['true', 'false', 'null'], true))) {
            $index++;
            return match ($value) {
                'true' => true,
                'false' => false,
                'null' => null,
                default => $value + 0,
            };
        }

        // Functions and other expressions are skipped as one opaque value.
        $depth = 0;
        for (; isset($tokens[$index]); $index++) {
            [$type, $value] = $tokens[$index];
            if ($type !== 'punctuation') {
                continue;
            }
            if (in_array($value, ['{', '[', '('], true)) {
                $depth++;
            } elseif ($depth === 0 && in_array($value, [',', '}', ']'], true)) {
                return self::OPAQUE;
            } elseif (in_array($value, ['}', ']', ')'], true)) {
                $depth--;
            }
        }
        throw new \UnexpectedValueException('Unclosed expression.');
    }

    private function mentions(array $tokens, string $word): bool
    {
        foreach ($tokens as [$type, $value]) {
            if ($type !== 'punctuation' && $value === $word) {
                return true;
            }
        }
        return false;
    }

    /** @return array<int, array{0: string, 1: string}> */
    private function tokens(string $source): array
    {
        $tokens = [];
        $length = strlen($source);
        for ($i = 0; $i < $length;) {
            $char = $source[$i];
            if (ctype_space($char)) {
                $i++;
            } elseif ($char === '/' && ($source[$i + 1] ?? '') === '/') {
                $end = strpos($source, "\n", $i);
                $i = $end === false ? $length : $end;
            } elseif ($char === '/' && ($source[$i + 1] ?? '') === '*') {
                $end = strpos($source, '*/', $i + 2);
                $i = $end === false ? $length : $end + 2;
            } elseif ($char === '/' && in_array(end($tokens)[1] ?? '(', ['(', ',', '=', ':', '[', '!', '&', '|', '?', '{', ';', 'return'], true)
                && preg_match('~\G/(?:\\\\.|\[(?:\\\\.|[^\]\\\\\n])*\]|[^/\\\\\n\[])+/[a-z]*~', $source, $match, 0, $i)
            ) {
                $tokens[] = ['string', $match[0]];
                $i += strlen($match[0]);
            } elseif ($char === '"' || $char === "'" || $char === '`') {
                $text = '';
                for ($i++; $i < $length && $source[$i] !== $char; $i++) {
                    if ($source[$i] === '\\') {
                        $i++;
                    }
                    $text .= $source[$i] ?? '';
                }
                $i++;
                $tokens[] = ['string', $text];
            } elseif (preg_match('/\G[\w$.-]+/', $source, $match, 0, $i)) {
                $tokens[] = ['word', $match[0]];
                $i += strlen($match[0]);
            } else {
                $tokens[] = ['punctuation', $char];
                $i++;
            }
        }
        return $tokens;
    }
}
