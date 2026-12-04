<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

/**
 * Rescales rem lengths in declarations for pages that keep Magento's 62.5% root font size.
 *
 * Selectors and at-rule preludes (media and container queries) keep their values, as do strings, comments and url().
 */
class RemScale
{
    public const MAGENTO_ROOT = 0.625;

    private const NUMBER = '/(?<![\w.\\\\-])(-?(?:\d+\.?\d*|\.\d+)(?:e[+-]?\d+)?)rem(?![\w-])/i';

    public function apply(string $css, float $root = self::MAGENTO_ROOT): string
    {
        $output = '';
        /** @var list<array{string, bool}> $parts text pieces of the current segment; true marks a protected piece */
        $parts = [];
        $plain = '';
        $length = strlen($css);
        for ($i = 0; $i < $length; $i++) {
            $char = $css[$i];
            // An escaped quote or brace in a selector (before:content-['']) opens no string and ends no segment.
            if ($char === '\\') {
                $plain .= substr($css, $i, 2);
                $i++;
                continue;
            }
            $end = match (true) {
                $char === '"', $char === "'" => $this->skipString($css, $i, $char),
                $char === '/' && ($css[$i + 1] ?? '') === '*' => $this->skipComment($css, $i),
                ($char === 'u' || $char === 'U') && strncasecmp(substr($css, $i, 4), 'url(', 4) === 0
                    && ($i === 0 || !preg_match('/[\w-]/', $css[$i - 1])) => $this->skipUrl($css, $i + 4),
                default => null,
            };
            if ($end !== null) {
                $parts[] = [$plain, false];
                $parts[] = [substr($css, $i, $end - $i + 1), true];
                $plain = '';
                $i = $end;
                continue;
            }
            if ($char === '{' || $char === ';' || $char === '}') {
                $parts[] = [$plain, false];
                $output .= $this->finish($parts, $char !== '{', $root) . $char;
                $parts = [];
                $plain = '';
                continue;
            }
            $plain .= $char;
        }
        $parts[] = [$plain, false];

        return $output . $this->finish($parts, true, $root);
    }

    /** @param list<array{string, bool}> $parts */
    private function finish(array $parts, bool $declaration, float $root): string
    {
        $unprotected = implode('', array_map(static fn (array $part): string => $part[1] ? ' ' : $part[0], $parts));
        $scale = $declaration && str_contains($unprotected, ':') && !str_starts_with(ltrim($unprotected), '@')
            && stripos($unprotected, 'rem') !== false;
        $text = '';
        foreach ($parts as [$piece, $protected]) {
            $text .= $scale && !$protected ? $this->scale($piece, $root) : $piece;
        }

        return $text;
    }

    private function scale(string $value, float $root): string
    {
        return preg_replace_callback(
            self::NUMBER,
            fn (array $match): string => $this->format((float) $match[1] / $root) . 'rem',
            $value
        ) ?? $value;
    }

    private function format(float $value): string
    {
        $rounded = round($value, 6);
        if ($rounded == 0.0) {
            return '0';
        }
        $text = rtrim(rtrim(number_format(abs($rounded), 6, '.', ''), '0'), '.');
        if (str_starts_with($text, '0.')) {
            $text = substr($text, 1);
        }

        return ($rounded < 0 ? '-' : '') . $text;
    }

    private function skipString(string $css, int $start, string $quote): int
    {
        $length = strlen($css);
        for ($i = $start + 1; $i < $length; $i++) {
            if ($css[$i] === '\\') {
                $i++;
            } elseif ($css[$i] === $quote || $css[$i] === "\n") {
                return $i;
            }
        }

        return $length - 1;
    }

    private function skipComment(string $css, int $start): int
    {
        $end = strpos($css, '*/', $start + 2);

        return $end === false ? strlen($css) - 1 : $end + 1;
    }

    private function skipUrl(string $css, int $start): int
    {
        $length = strlen($css);
        for ($i = $start; $i < $length; $i++) {
            $char = $css[$i];
            if ($char === '"' || $char === "'") {
                $i = $this->skipString($css, $i, $char);
            } elseif ($char === '\\') {
                $i++;
            } elseif ($char === ')') {
                return $i;
            }
        }

        return $length - 1;
    }
}
