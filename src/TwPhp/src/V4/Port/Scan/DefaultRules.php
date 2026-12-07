<?php

declare(strict_types=1);

namespace Hyva\TwPhp\V4\Port\Scan;

/**
 * The built-in auto source detection rules (`auto_source_detection::RULES`): ignored directories, extensions, file
 * names and (files only) binary extensions. Equivalent to the two gitignore matchers of the Rust code, but done with
 * hash lookups since all rules are basename rules.
 */
final class DefaultRules implements IgnoreMatcher
{
    /** @var array<string,list<string>> */
    private static $lists = [];

    /** @var array<string,bool> */
    private $dirs;
    /** @var array<string,bool> */
    private $exts;
    /** @var array<string,bool> */
    private $files;
    /** @var list<string> regexes of the file rules that contain a wildcard (`.env.*`) */
    private $filePatterns = [];
    /** @var array<string,bool> */
    private $binary;

    public function __construct()
    {
        $this->dirs = array_fill_keys(self::lines('ignored-content-dirs'), true);
        $this->exts = array_fill_keys(self::lines('ignored-extensions'), true);
        $this->files = [];
        foreach (self::lines('ignored-files') as $line) {
            if (strpos($line, '*') === false) {
                $this->files[$line] = true;
            } else {
                // a gitignore basename glob: `*` matches any run of characters (there is no `/` in a basename)
                $this->filePatterns[] = '/^' . str_replace('\\*', '.*', preg_quote($line, '/')) . '$/D';
            }
        }
        $this->binary = array_fill_keys(self::lines('binary-extensions'), true);
    }

    /** @return list<string> */
    public static function lines(string $name): array
    {
        if (!isset(self::$lists[$name])) {
            $raw = (string) file_get_contents(__DIR__ . '/../../../../resources/v4/scan/' . $name . '.txt');
            $out = [];
            foreach (explode("\n", trim($raw)) as $l) {
                $l = rtrim($l, "\r");
                if ($l !== '' && $l[0] !== '#') {
                    $out[] = $l;
                }
            }
            self::$lists[$name] = $out;
        }

        return self::$lists[$name];
    }

    /** Names of the ignored content directories (`IGNORED_CONTENT_DIRS`). */
    public static function ignoredContentDirs(): array
    {
        return self::lines('ignored-content-dirs');
    }

    /** Pattern that Tailwind uses for binary extensions inside `@source` ignores: `*.{a,b,c}` */
    public static function binaryExtensionsGlob(): string
    {
        return '*.{' . implode(',', self::lines('binary-extensions')) . '}';
    }

    public function root(): string
    {
        return '';
    }

    public function matched(string $path, bool $isDir): int
    {
        $slash = strrpos($path, '/');
        $base = $slash === false ? $path : substr($path, $slash + 1);
        if ($isDir && isset($this->dirs[$base])) {
            return self::IGNORE;
        }
        if (isset($this->files[$base])) {
            return self::IGNORE;
        }
        foreach ($this->filePatterns as $re) {
            if (preg_match($re, $base) === 1) {
                return self::IGNORE;
            }
        }
        // `*.ext`: any dot-suffix of the basename
        $pos = strpos($base, '.');
        while ($pos !== false) {
            $ext = substr($base, $pos + 1);
            if (isset($this->exts[$ext]) || (!$isDir && isset($this->binary[$ext]))) {
                return self::IGNORE;
            }
            $pos = strpos($base, '.', $pos + 1);
        }

        return self::NONE;
    }
}
