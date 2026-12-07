<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use FilesystemIterator;
use InvalidArgumentException;
use Magento\Framework\Component\ComponentRegistrar;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Module\ModuleListInterface;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Psr\Log\LoggerInterface;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Finds the modules that contribute to the admin stylesheet.
 *
 * A module takes part when it is enabled and ships `view/adminhtml/tailwind/hyva-admin.json`:
 *
 *     {
 *         "source": "view/adminhtml/tailwind/module.css",
 *         "scan": {
 *             "view/adminhtml/templates": ["phtml"],
 *             "view/adminhtml/layout": ["xml"],
 *             "Vendor_Other::view/adminhtml/templates/widget": ["phtml"]
 *         }
 *     }
 *
 * `scan` maps a directory or file to the file extensions read for Tailwind classes (an empty list reads every file).
 * Paths are relative to the module, or to another enabled module when prefixed with its name. `source` is optional.
 * Older manifests with a `scan` list and a compiled `asset` still work: each listed path is read in full and the
 * asset is ignored.
 */
class Registry implements ResetAfterRequestInterface
{
    public const HOST = 'Hyva_AdminShell';
    public const MANIFEST = self::TAILWIND . '/hyva-admin.json';
    private const TAILWIND = 'view/adminhtml/tailwind';
    private const SCHEMA = 3;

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
     * module is added, removed or edited.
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
            $inputs = [];
            foreach ($entries as $module => $entry) {
                $inputs[$module] = $this->describeInputs($entry);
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
            $scan[$resolved] = isset($scan[$resolved]) && ($scan[$resolved] === [] || $extensions === [])
                ? []
                : array_values(array_unique([...($scan[$resolved] ?? []), ...$extensions]));
        }

        return new Entry($module, $root, $source, $scan, $this->stylesheets($root));
    }

    /**
     * The absolute path of a scanned directory or file, or null when it does not exist or its module is not enabled.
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
        $real = $this->file->getRealPath($root . '/' . $this->relativePath($path));

        return $real !== false && str_starts_with($real, $root . '/') ? $real : null;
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
            if (!is_string($extension) || !preg_match('~^[a-z0-9]{1,12}$~D', $extension)) {
                throw new InvalidArgumentException('File extensions are lowercase letters and digits without a dot.');
            }
        }

        return array_values(array_unique($extensions));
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

    private function relativePath(mixed $path): string
    {
        if (!is_string($path) || !preg_match('~^[\w.-]+(?:/[\w.-]+)*$~D', $path)
            || array_intersect(explode('/', $path), ['.', '..'])
        ) {
            throw new InvalidArgumentException('Style paths must be relative to a module.');
        }

        return $path;
    }

    /** @return array<string, string> path => "size:mtime" */
    private function describeInputs(Entry $entry): array
    {
        $inputs = [];
        foreach ($entry->inputs as $relative) {
            $path = $entry->root . '/' . $relative;
            $inputs[$path] = $this->file->isFile($path) ? $this->describeFile($path) : 'missing';
        }
        foreach ($entry->scan as $path => $extensions) {
            if ($this->file->isFile($path)) {
                $inputs[$path] = $this->describeFile($path);
                continue;
            }
            if (!$this->file->isDirectory($path)) {
                $inputs[$path] = 'missing';
                continue;
            }
            $directory = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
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
