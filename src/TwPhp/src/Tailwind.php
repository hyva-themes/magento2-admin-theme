<?php

declare(strict_types=1);

namespace Hyva\TwPhp;

use InvalidArgumentException;
use Hyva\TwPhp\V3\Config;

/**
 * Entry point that picks the engine for the Tailwind CSS major version: 3 (`@tailwind base/components/utilities`,
 * `tailwind.config.*`) or 4 (`@import "tailwindcss"`, `@theme`, `@plugin`, …).
 */
final class Tailwind
{
    /**
     * Guesses the version from the entry stylesheet: Tailwind 4 when v4-only syntax is present (`@import "tailwindcss"`,
     * `@theme`, `@plugin`, `@source`, `@utility`, `@custom-variant`, `@reference`). The legacy imports
     * `@import "tailwindcss/base|components|utilities|screens|variants"` are valid in both majors: for those the
     * project's package.json decides when `$dir` is given, otherwise Tailwind 3 is assumed.
     */
    public static function detectVersion(?string $css, ?string $dir = null): int
    {
        if ($css === null) {
            return 3;
        }
        if (preg_match('/@import\s+(?:url\()?\s*["\']tailwindcss(?:["\']|\/(?:theme|preflight|index)\b)|@theme\b|@plugin\b|@source\b|@utility\b|@custom-variant\b|@reference\b/', $css)) {
            return 4;
        }
        if ($dir !== null && preg_match('/@import\s+(?:url\()?\s*["\']tailwindcss\/(?:base|components|utilities|screens|variants)\b/', $css)) {
            return self::detectProjectVersion($dir) === 4 ? 4 : 3;
        }
        return 3;
    }

    /** The version named by a project's package.json (`tailwindcss` dependency), or null. */
    public static function detectProjectVersion(string $dir): ?int
    {
        $file = rtrim($dir, '/') . '/package.json';
        $json = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($json)) {
            return null;
        }
        foreach (['dependencies', 'devDependencies'] as $section) {
            $v = $json[$section]['tailwindcss'] ?? null;
            if (is_string($v) && preg_match('/(\d+)/', $v, $m)) {
                return (int)$m[1];
            }
        }
        return null;
    }

    /**
     * @param array<string,mixed>|string|Config|null $config
     * @param int|null $version force 3 or 4; by default it is detected from $css
     */
    public static function create($config = null, ?string $css = null, ?int $version = null, ?string $cwd = null): CompilerInterface
    {
        $version ??= self::detectVersion($css);
        switch ($version) {
            case 3:
                return new Compiler($config, $cwd);
            case 4:
                return new V4\Compiler($config, $cwd);
            default:
                throw new InvalidArgumentException("Unsupported Tailwind CSS version: $version");
        }
    }
}
