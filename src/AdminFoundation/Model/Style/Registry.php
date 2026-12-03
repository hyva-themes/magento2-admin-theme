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
 * Finds the modules that contribute to the admin stylesheet, by convention.
 *
 * A module takes part when it is enabled and has `view/adminhtml/tailwind/module.css` or a
 * `view/adminhtml/layout/hyva_*.xml` file. Its templates, layout, UI components, JavaScript and view-related PHP are
 * scanned for Tailwind classes. Magento core and other modules are not scanned: their class names (grid, hidden,
 * container) are also Tailwind utilities.
 */
class Registry implements ResetAfterRequestInterface
{
    public const HOST = 'Hyva_AdminShell';
    public const HOST_SOURCE = self::TAILWIND . '/host.css';
    public const MODULE_SOURCE = self::TAILWIND . '/module.css';
    private const TAILWIND = 'view/adminhtml/tailwind';
    /** Before 2.0 a module declared its sources in this file. Its paths are still read; the compiled asset is not. */
    private const LEGACY_MANIFEST = self::TAILWIND . '/hyva-admin.json';
    private const SCHEMA = 2;
    private const HOST_SCAN = [
        'view/adminhtml/theme', 'Ui/ControlClasses.php', 'view/adminhtml/layout', 'view/adminhtml/templates/admin',
        'view/adminhtml/templates/dashboard', 'view/adminhtml/web/js/shell.js', 'view/adminhtml/web/js/tooltips.js',
        'view/adminhtml/web/js/toasts.js', 'view/adminhtml/web/js/composer.js',
        'view/adminhtml/web/js/notifications.js',
    ];
    private const CONVENTIONAL_SCAN = [
        'view/adminhtml/layout', 'view/adminhtml/page_layout', 'view/adminhtml/templates',
        'view/adminhtml/ui_component', 'view/adminhtml/web/js', 'view/base/templates', 'view/base/web/js',
        'Block', 'Ui', 'ViewModel',
    ];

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
            $root = (string) $this->registrar->getPath(ComponentRegistrar::MODULE, $module);
            if ($root === '') {
                continue;
            }

            try {
                $entry = $this->readEntry($module, $root);
                if ($entry !== null) {
                    $entries[$module] = $entry;
                }
            } catch (Throwable $exception) {
                $this->logger->warning('Hyvä Admin cannot read the style sources of ' . $module, [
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

    private function readEntry(string $module, string $root): ?Entry
    {
        $root = (string) $this->file->getRealPath($root);
        if ($module === self::HOST) {
            return new Entry($module, $root, self::HOST_SOURCE, $this->existing($root, self::HOST_SCAN), $this->stylesheets($root));
        }

        $source = $this->file->isFile($root . '/' . self::MODULE_SOURCE) ? self::MODULE_SOURCE : null;
        $scan = $this->existing($root, self::CONVENTIONAL_SCAN);
        if ($this->file->isFile($root . '/' . self::LEGACY_MANIFEST)) {
            $manifest = json_decode(
                $this->file->fileGetContents($root . '/' . self::LEGACY_MANIFEST),
                true,
                512,
                JSON_THROW_ON_ERROR
            );
            if (!is_array($manifest)) {
                throw new InvalidArgumentException('Expected a JSON object in ' . self::LEGACY_MANIFEST);
            }
            $source ??= isset($manifest['source']) ? $this->relativePath($manifest['source']) : null;
            foreach ((array) ($manifest['scan'] ?? []) as $path) {
                $scan[] = $this->relativePath($path);
            }
            $scan = $this->existing($root, $this->withoutNested($scan));
        } elseif ($source === null && !$this->file->search('hyva_*.xml', $root . '/view/adminhtml/layout')) {
            return null;
        }
        if ($source !== null && !$this->file->isFile($root . '/' . $source)) {
            throw new InvalidArgumentException('Missing module style source ' . $source);
        }

        return new Entry($module, $root, $source, $scan, $this->stylesheets($root));
    }

    /**
     * Keep only paths that exist inside the module.
     *
     * @param string[] $paths
     * @return string[]
     */
    private function existing(string $root, array $paths): array
    {
        return array_values(array_filter($paths, function (string $path) use ($root): bool {
            $real = $this->file->getRealPath($root . '/' . $path);
            return $real !== false && str_starts_with($real, $root . '/');
        }));
    }

    /**
     * Drop paths that sit inside another listed path.
     *
     * @param string[] $paths
     * @return string[]
     */
    private function withoutNested(array $paths): array
    {
        $paths = array_values(array_unique($paths));
        return array_values(array_filter($paths, static function (string $path) use ($paths): bool {
            foreach ($paths as $other) {
                if ($other !== $path && str_starts_with($path, $other . '/')) {
                    return false;
                }
            }
            return true;
        }));
    }

    /**
     * The module's Tailwind stylesheets. Any of them can be imported by the entry, so all are build inputs.
     *
     * @return string[]
     */
    private function stylesheets(string $root): array
    {
        if (!$this->file->isDirectory($root . '/' . self::TAILWIND)) {
            return [];
        }
        $files = array_map(
            static fn (string $path): string => self::TAILWIND . '/' . basename($path),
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
            throw new InvalidArgumentException('Style source paths must be relative to the module.');
        }

        return $path;
    }

    /** @return array<string, string> relative path => "size:mtime" */
    private function describeInputs(Entry $entry): array
    {
        $inputs = [];
        foreach ([...$entry->inputs, ...$entry->scan] as $relative) {
            $path = $entry->root . '/' . $relative;
            if (is_file($path)) {
                $inputs[$relative] = $this->describeFile($path);
                continue;
            }
            if (!is_dir($path)) {
                $inputs[$relative] = 'missing';
                continue;
            }
            $directory = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
            foreach (new RecursiveIteratorIterator($directory) as $file) {
                if ($file->isFile() && !$file->isLink()) {
                    $inputs[$relative . '/' . substr($file->getPathname(), strlen($path) + 1)]
                        = $file->getSize() . ':' . $file->getMTime();
                }
            }
        }
        ksort($inputs);

        return $inputs;
    }

    private function describeFile(string $path): string
    {
        clearstatcache(true, $path);
        return filesize($path) . ':' . filemtime($path);
    }
}
