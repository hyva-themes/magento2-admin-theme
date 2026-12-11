<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use FilesystemIterator;
use Hyva\TwPhp\V4\Port\Scan\Gitignore;
use Hyva\TwPhp\V4\Port\Scan\Glob;
use Hyva\TwPhp\V4\Port\Scan\IgnoreMatcher;
use Hyva\TwPhp\V4\Port\Scan\Sources;
use InvalidArgumentException;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Psr\Log\LoggerInterface;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Throwable;

/**
 * Finds the modules that contribute to the admin stylesheet.
 *
 * A module takes part when it is enabled and ships `view/adminhtml/tailwind/hyva-admin.json`:
 *
 *     {
 *         "source": "view/adminhtml/tailwind/module.css",
 *         "scan": {
 *             "view/adminhtml": ["phtml", "xml"],
 *             "view/adminhtml/web/js/*.js": [],
 *             "Vendor_Other::view/adminhtml/templates/widget": ["phtml"]
 *         },
 *         "exclude": ["view/adminhtml/web/js/vendor"],
 *         "safelist": ["bg-{red,green}-600"]
 *     }
 *
 * `scan` maps a directory, file or glob to the file extensions read for Tailwind classes (`*` or an empty list reads
 * every file). Paths are relative to the module, or to another enabled module when prefixed with its name. `exclude`
 * lists paths or globs that are not read, `safelist` class names that are always compiled (with brace expansion), and
 * `source` is optional. Older manifests with a `scan` list and a compiled `asset` still work: each listed path is read
 * in full and the asset is ignored.
 */
class Registry implements ResetAfterRequestInterface
{
    public const HOST = 'Hyva_AdminShell';
    public const MANIFEST = self::TAILWIND . '/hyva-admin.json';
    private const TAILWIND = 'view/adminhtml/tailwind';
    private const SCHEMA = 3;
    /** Bytes of one safelist entry, like tw-php's limit for a scanned candidate. */
    private const SAFELIST_LENGTH = 4096;
    /** Class names one manifest's safelist may expand to. */
    private const SAFELIST_SIZE = 1000;

    /** @var array<string, Entry>|null */
    private ?array $entries = null;
    /** @var array<string, ?string> */
    private array $fingerprints = [];

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ComponentRegistrar $registrar,
        private readonly File $file,
        private readonly LoggerInterface $logger,
        private readonly ThemeSources $themeSources
    ) {
    }

    /** @return array<string, Entry> the host first, then modules in module order */
    public function getEntries(): array
    {
        if ($this->entries !== null) {
            return $this->entries;
        }

        $entries = [];
        foreach ($this->moduleList->getNames() as $module) {
            $root = $this->moduleRoot($module);
            if ($root === null || !$this->file->isFile($root . '/' . self::MANIFEST)) {
                continue;
            }

            try {
                $entries[$module] = $this->readEntry($module, $root);
            } catch (Throwable $exception) {
                $this->logger->warning('Hyvä Admin cannot read the style manifest of ' . $module, [
                    'exception' => $exception,
                ]);
            }
        }

        if (isset($entries[self::HOST])) {
            $entries = [self::HOST => $entries[self::HOST]] + $entries;
        }

        return $this->entries = $entries;
    }

    /** @return array<string, Entry> */
    public function sources(string $theme): array
    {
        return $this->getEntries() + $this->themeSources->getEntries($theme);
    }

    public function releaseKey(string $theme, string $version): string
    {
        return hash('sha256', json_encode([$theme, $version, $this->moduleList->getNames()], JSON_THROW_ON_ERROR));
    }

    public function _resetState(): void
    {
        $this->entries = null;
        $this->fingerprints = [];
    }

    /**
     * A digest of every input path with its size and modification time. It changes when a source, scanned file or
     * module is added, removed or edited, and not for a file that every build leaves out.
     */
    public function fingerprint(string $theme = ThemeSources::BASE, bool $refresh = false): ?string
    {
        if ($refresh) {
            $this->_resetState();
        } elseif (array_key_exists($theme, $this->fingerprints)) {
            return $this->fingerprints[$theme];
        }

        return $this->fingerprints[$theme] = $this->computeFingerprint($theme);
    }

    private function computeFingerprint(string $theme): ?string
    {
        try {
            $entries = $this->sources($theme);
            if (!isset($entries[self::HOST])) {
                return null;
            }
            $exclusions = $this->exclusions($entries);
            $inputs = [];
            foreach ($entries as $module => $entry) {
                $inputs[$module] = $this->describeInputs($entry, $exclusions);
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Unable to fingerprint Hyvä Admin styles', ['exception' => $exception]);
            return null;
        }

        return hash('sha256', json_encode([self::SCHEMA, $theme, $inputs], JSON_THROW_ON_ERROR));
    }

    private function readEntry(string $module, string $root): Entry
    {
        $manifest = json_decode($this->file->fileGetContents($root . '/' . self::MANIFEST), true, 32, JSON_THROW_ON_ERROR);
        if (!is_array($manifest) || array_is_list($manifest) && $manifest !== []) {
            throw new InvalidArgumentException('Expected a JSON object in ' . self::MANIFEST);
        }

        $source = isset($manifest['source']) ? $this->relativePath($manifest['source']) : null;
        if ($source !== null && !$this->file->isFile($root . '/' . $source)) {
            throw new InvalidArgumentException('Missing module style source ' . $source);
        }

        $declared = $manifest['scan'] ?? [];
        if (!is_array($declared)) {
            throw new InvalidArgumentException('Expected "scan" to map paths to file extensions.');
        }
        $scan = [];
        foreach (array_is_list($declared) ? array_fill_keys($declared, []) : $declared as $path => $extensions) {
            $resolved = $this->resolve($root, (string) $path);
            if ($resolved === null) {
                continue;
            }
            $extensions = $this->extensions($extensions);
            if ($extensions === ['*'] && !self::isGlob($resolved)) {
                // A folder without a glob reads every file for an empty list already.
                $extensions = [];
            }
            $scan[$resolved] = isset($scan[$resolved]) && ($scan[$resolved] === [] || $extensions === [])
                ? []
                : array_values(array_unique([...($scan[$resolved] ?? []), ...$extensions]));
        }

        $declared = $manifest['exclude'] ?? [];
        if (!is_array($declared) || !array_is_list($declared)) {
            throw new InvalidArgumentException('Expected "exclude" to list paths.');
        }
        $exclude = [];
        foreach ($declared as $path) {
            $resolved = $this->resolve($root, is_string($path) ? $path : '');
            if ($resolved !== null) {
                $exclude[] = $resolved;
            }
        }

        return new Entry(
            $module,
            $root,
            $source,
            $scan,
            $this->stylesheets($root),
            array_values(array_unique($exclude)),
            $this->safelist($manifest['safelist'] ?? [])
        );
    }

    /** Whether a scan or exclude path is a glob (`*`, `**` or `{a,b}`) rather than a folder or file. */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared, stateless path check.
    public static function isGlob(string $path): bool
    {
        return strpbrk($path, '*{') !== false;
    }

    /**
     * The absolute path of a scanned directory, file or glob, or null when it does not exist or its module is not
     * enabled. For a glob, the folder before its first wildcard must exist.
     */
    private function resolve(string $root, string $path): ?string
    {
        if (preg_match('~^([A-Z][A-Za-z0-9]*_[A-Za-z0-9]+)::(.+)$~D', $path, $match)) {
            $root = $this->moduleList->has($match[1]) ? $this->moduleRoot($match[1]) : null;
            $path = $match[2];
            if ($root === null) {
                return null;
            }
        }
        $segments = explode('/', $this->relativePath($path, true));
        $folder = [];
        foreach ($segments as $segment) {
            if (self::isGlob($segment)) {
                break;
            }
            $folder[] = $segment;
        }
        $glob = array_slice($segments, count($folder));
        $real = $this->file->getRealPath($folder === [] ? $root : $root . '/' . implode('/', $folder));
        if ($real === false || !($real === $root && $glob !== [] || str_starts_with($real, $root . '/'))) {
            return null;
        }

        return $glob === [] ? $real : $real . '/' . implode('/', $glob);
    }

    /**
     * Class names that are always compiled. Each entry may use brace expansion (`bg-{red,green}-600`,
     * `w-{1..4}`), which tw-php's `@source inline()` performs.
     *
     * @return string[]
     */
    private function safelist(mixed $safelist): array
    {
        if (!is_array($safelist) || !array_is_list($safelist)) {
            throw new InvalidArgumentException('Expected "safelist" to list class names.');
        }
        $total = 0;
        foreach ($safelist as $candidate) {
            // No whitespace, quotes, backslashes or control characters: each entry is one candidate in a CSS string.
            if (!is_string($candidate) || strlen($candidate) > self::SAFELIST_LENGTH
                || !preg_match('~^[^\s"\\\\\x00-\x1f\x7f]+$~D', $candidate)
            ) {
                throw new InvalidArgumentException('Safelist entries are class names without spaces, double quotes or backslashes.');
            }
            $total += $this->expansions($candidate) ?? throw new InvalidArgumentException(
                'Unbalanced braces or a zero step in safelist entry ' . $candidate
            );
            if ($total > self::SAFELIST_SIZE) {
                throw new InvalidArgumentException(
                    sprintf('A safelist may expand to at most %d class names.', self::SAFELIST_SIZE)
                );
            }
        }

        return array_values(array_unique($safelist));
    }

    /**
     * How many class names a brace pattern expands to (at most SAFELIST_SIZE + 1), or null for unbalanced braces.
     */
    private function expansions(string $pattern): ?int
    {
        $start = strpos($pattern, '{');
        if ($start === false) {
            return 1;
        }
        $depth = 0;
        $parts = [];
        $part = $start + 1;
        for ($i = $start, $length = strlen($pattern); $i < $length; $i++) {
            if ($pattern[$i] === '{') {
                $depth++;
            } elseif ($pattern[$i] === '}' && --$depth === 0) {
                break;
            } elseif ($pattern[$i] === ',' && $depth === 1) {
                $parts[] = substr($pattern, $part, $i - $part);
                $part = $i + 1;
            }
        }
        $rest = $depth === 0 ? $this->expansions(substr($pattern, $i + 1)) : null;
        if ($rest === null) {
            return null;
        }
        $parts[] = substr($pattern, $part, $i - $part);
        if (count($parts) === 1 && preg_match('~^(-?\d+)\.\.(-?\d+)(?:\.\.(-?\d+))?$~D', $parts[0], $range)) {
            $step = abs((int) ($range[3] ?? 1));
            if ($step === 0) {
                return null;
            }
            $count = min(intdiv(abs((int) $range[2] - (int) $range[1]), $step) + 1, self::SAFELIST_SIZE + 1);
        } else {
            $count = 0;
            foreach ($parts as $alternative) {
                $expansions = $this->expansions($alternative);
                if ($expansions === null) {
                    return null;
                }
                $count = min($count + $expansions, self::SAFELIST_SIZE + 1);
            }
        }

        return min($count * $rest, self::SAFELIST_SIZE + 1);
    }

    private function moduleRoot(string $module): ?string
    {
        $path = (string) $this->registrar->getPath(ComponentRegistrar::MODULE, $module);
        $real = $path === '' ? false : $this->file->getRealPath($path);

        return $real === false ? null : $real;
    }

    /** @return string[] */
    private function extensions(mixed $extensions): array
    {
        if (!is_array($extensions)) {
            throw new InvalidArgumentException('Expected a list of file extensions such as ["phtml", "xml"].');
        }
        foreach ($extensions as $extension) {
            if (!is_string($extension) || !preg_match('~^(?:[a-z0-9]{1,12}|\*)$~D', $extension)) {
                throw new InvalidArgumentException('File extensions are lowercase letters and digits without a dot, or "*".');
            }
        }

        return in_array('*', $extensions, true) ? ['*'] : array_values(array_unique($extensions));
    }

    /**
     * The module's Tailwind stylesheets. Any of them can be imported by the source, so all are build inputs.
     *
     * @return string[]
     */
    private function stylesheets(string $root): array
    {
        if (!$this->file->isDirectory($root . '/' . self::TAILWIND)) {
            return [];
        }
        $files = array_map(
            static fn (string $path): string => self::TAILWIND . '/' . (new \SplFileInfo(rtrim($path, '/')))->getFilename(),
            $this->file->search('*.css', $root . '/' . self::TAILWIND)
        );
        sort($files);

        return $files;
    }

    /** @param bool $glob allow `*` and `{a,b}` (never `..`, which brace expansion could turn into a parent folder) */
    private function relativePath(mixed $path, bool $glob = false): string
    {
        if (!is_string($path) || !preg_match($glob ? '~^[\w.*{},-]+(?:/[\w.*{},-]+)*$~D' : '~^[\w.-]+(?:/[\w.-]+)*$~D', $path)
            || array_intersect(explode('/', $path), ['.', '..']) || self::isGlob($path) && str_contains($path, '..')
        ) {
            throw new InvalidArgumentException('Style paths must be relative to a module.');
        }

        return $path;
    }

    /**
     * The `@source not` paths of every manifest as tw-php matches them: they apply to every scanned path, and win over
     * the scan paths.
     *
     * @param array<string, Entry> $entries
     * @return Gitignore[]
     */
    private function exclusions(array $entries): array
    {
        $exclusions = [];
        foreach ($entries as $entry) {
            foreach ($entry->exclude as $path) {
                foreach (Glob::expandBraces($path) ?? [$path] as $pattern) {
                    $source = Sources::optimize(['base' => '/', 'pattern' => $pattern, 'negated' => true]);
                    $exclusion = new Gitignore($source['base']);
                    $exclusion->addLine($source['pattern']);
                    $exclusions[] = $exclusion;
                }
            }
        }

        return $exclusions;
    }

    /**
     * @param Gitignore[] $exclusions
     * @param bool $parents also when a parent folder is excluded (the walk below a scan path checks each folder)
     */
    private function isExcluded(array $exclusions, string $path, bool $isDir, bool $parents = false): bool
    {
        foreach ($exclusions as $exclusion) {
            if (str_starts_with($path, rtrim($exclusion->root(), '/') . '/')
                && ($parents ? $exclusion->matchedPathOrAnyParents($path, $isDir) : $exclusion->matched($path, $isDir))
                    === IgnoreMatcher::IGNORE
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param Gitignore[] $exclusions
     * @return array<string, string> path => "size:mtime"
     */
    private function describeInputs(Entry $entry, array $exclusions): array
    {
        $inputs = [];
        // The manifest itself: a changed exclude or safelist changes the build. The source may sit outside the
        // tailwind folder.
        $own = $entry->source === null ? [self::MANIFEST] : [self::MANIFEST, $entry->source];
        foreach ([...$own, ...$entry->inputs] as $relative) {
            $path = $entry->root . '/' . $relative;
            if ($this->file->isFile($path)) {
                $inputs[$path] = $this->describeFile($path);
            } elseif ($relative !== self::MANIFEST) {
                $inputs[$path] = 'missing';
            }
        }
        foreach ($entry->scan as $path => $extensions) {
            if (self::isGlob($path)) {
                // Every file below the folder before the first wildcard: more than the glob matches, never less.
                $path = (string) preg_replace('~/[^/]*[*{].*$~s', '', $path);
                $extensions = $extensions === ['*'] ? [] : $extensions;
            }
            if ($this->file->isFile($path)) {
                if (!$this->isExcluded($exclusions, $path, false, true)) {
                    $inputs[$path] = $this->describeFile($path);
                }
                continue;
            }
            if (!$this->file->isDirectory($path)) {
                $inputs[$path] = 'missing';
                continue;
            }
            if ($this->isExcluded($exclusions, $path, true, true)) {
                continue;
            }
            $directory = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
            if ($exclusions !== []) {
                $directory = new RecursiveCallbackFilterIterator(
                    $directory,
                    fn (SplFileInfo $file): bool => !$this->isExcluded($exclusions, $file->getPathname(), $file->isDir())
                );
            }
            foreach (new RecursiveIteratorIterator($directory) as $file) {
                if ($file->isFile() && !$file->isLink()
                    && ($extensions === [] || in_array(strtolower($file->getExtension()), $extensions, true))
                ) {
                    $inputs[$file->getPathname()] = $file->getSize() . ':' . $file->getMTime();
                }
            }
        }
        ksort($inputs);

        return $inputs;
    }

    private function describeFile(string $path): string
    {
        clearstatcache(true, $path);
        $stat = $this->file->stat($path);

        return $stat['size'] . ':' . $stat['mtime'];
    }
}
