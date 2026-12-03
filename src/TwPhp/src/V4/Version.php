<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4;

/**
 * The Tailwind CSS version this engine is a port of, and the versions it was verified against.
 *
 * `VERSION` is the release whose source (`packages/tailwindcss`, the Oxide scanner crate) was ported and whose own test suite
 * runs green against the PHP code. `VERIFIED` lists the exact npm `tailwindcss` releases the differential suites and the
 * golden builds were run against (the oracle). A project that builds its stylesheet with a newer Tailwind than
 * {@see self::newestVerified()} may get CSS that differs from the real build: `isNewerThanVerified()` lets tooling (the
 * compiler module's doctor) warn about that. The 4.1.17 behaviour of the previous port is not kept: the engine targets the
 * 4.3 line only.
 */
final class Version
{
    /** The Tailwind CSS release that was ported. */
    public const VERSION = '4.3.3';

    /** The release line of {@see self::VERSION} (`major.minor`). */
    public const SERIES = '4.3';

    /**
     * npm `tailwindcss` releases the engine was verified against, oldest first.
     *
     * 4.3.1 is what a Hyvä theme lock file pins; 4.3.2 and 4.3.3 changed output (spacing of `0`, default fonts, nesting
     * handling, preflight), see docs/TAILWIND-4.3-PORT.md. The engine follows 4.3.3.
     *
     * @var list<string>
     */
    public const VERIFIED = ['4.3.3'];

    /** @return list<string> */
    public static function verified(): array
    {
        return self::VERIFIED;
    }

    /** The newest Tailwind release the engine was verified against. */
    public static function newestVerified(): string
    {
        return self::VERIFIED[count(self::VERIFIED) - 1];
    }

    /**
     * Parses `4.3.3`, `v4.3.3`, `4.3.3-beta.1` into `[major, minor, patch]` (missing parts are 0, a pre-release suffix is
     * ignored); null when the string does not start with a version.
     *
     * @return array{0:int,1:int,2:int}|null
     */
    public static function parse(string $version): ?array
    {
        if (preg_match('/^\s*v?(\d+)(?:\.(\d+))?(?:\.(\d+))?/', $version, $m) !== 1) {
            return null;
        }

        return [(int) $m[1], (int) ($m[2] ?? 0), (int) ($m[3] ?? 0)];
    }

    /**
     * Lower bound of an npm version range as written in a `package.json` (`^4.3.1`, `~4.3`, `>=4.2.0 <5`, `4.x`, `4.3.3`);
     * the version itself for a plain version. Null when no version can be read from it.
     *
     * @return array{0:int,1:int,2:int}|null
     */
    public static function lowerBound(string $range): ?array
    {
        if (preg_match('/(\d+)(?:\.(\d+|x|\*))?(?:\.(\d+|x|\*))?/i', $range, $m) !== 1) {
            return null;
        }

        return [
            (int) $m[1],
            isset($m[2]) && ctype_digit($m[2]) ? (int) $m[2] : 0,
            isset($m[3]) && ctype_digit($m[3]) ? (int) $m[3] : 0,
        ];
    }

    /** `<=>` of two version strings (-1, 0, 1); null when one of them cannot be parsed. */
    public static function compare(string $a, string $b): ?int
    {
        $pa = self::parse($a);
        $pb = self::parse($b);
        if ($pa === null || $pb === null) {
            return null;
        }

        return $pa <=> $pb;
    }

    /**
     * Whether a resolved Tailwind version (for example `4.4.0` from `node_modules/tailwindcss/package.json`) is newer than
     * the newest verified release: the generated CSS may then differ from the real build.
     */
    public static function isNewerThanVerified(string $version): bool
    {
        $c = self::compare($version, self::newestVerified());

        return $c !== null && $c > 0;
    }

    /** Whether the version is exactly one of the verified releases. */
    public static function isVerified(string $version): bool
    {
        foreach (self::VERIFIED as $v) {
            if (self::compare($version, $v) === 0) {
                return true;
            }
        }

        return false;
    }

    /**
     * What the doctor should say about the Tailwind version of a theme.
     *
     *  - `verified`:   exactly a verified release
     *  - `same-series`: another release of the verified line (4.3.x): expected to match, not verified
     *  - `newer`:      a newer line (or a range that allows one): fidelity is not verified, warn
     *  - `older`:      an older line (4.2 and before): the engine follows 4.3 behaviour, output differs
     *  - `unknown`:    nothing to read
     *
     * @param string $versionOrRange a resolved version, or the range of the theme's `package.json` dependency
     */
    public static function assess(string $versionOrRange): string
    {
        $v = self::lowerBound($versionOrRange);
        if ($v === null) {
            return 'unknown';
        }

        $text = $v[0] . '.' . $v[1] . '.' . $v[2];
        if (self::isVerified($text) && preg_match('/^\s*v?\d+\.\d+\.\d+\s*$/', $versionOrRange) === 1) {
            return 'verified';
        }

        $series = explode('.', self::SERIES);
        $line = [$v[0], $v[1]];
        $target = [(int) $series[0], (int) $series[1]];
        if ($line === $target) {
            return 'same-series';
        }

        return $line > $target ? 'newer' : 'older';
    }
}
