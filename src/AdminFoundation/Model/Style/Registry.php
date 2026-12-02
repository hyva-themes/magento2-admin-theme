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

class Registry implements ResetAfterRequestInterface
{
    public const HOST = 'Hyva_AdminShell';
    public const HOST_ASSET = self::HOST . '::css/admin.css';
    private const MANIFEST = 'view/adminhtml/tailwind/hyva-admin.json';
    private const SCHEMA = 1;

    private array $entries = [];

    public function __construct(
        private readonly ModuleListInterface $moduleList,
        private readonly ComponentRegistrar $registrar,
        private readonly File $file,
        private readonly LoggerInterface $logger,
        private readonly ThemeSources $themeSources
    ) {
    }

    /** @return array<string, Entry> */
    public function getEntries(bool $scanOnlyModules = true): array
    {
        if (isset($this->entries[(int) $scanOnlyModules])) {
            return $this->entries[(int) $scanOnlyModules];
        }

        $entries = [];
        foreach ($this->moduleList->getNames() as $module) {
            $root = (string) $this->registrar->getPath(ComponentRegistrar::MODULE, $module);
            if ($root === '') {
                continue;
            }

            try {
                if ($this->file->isExists($root . '/' . self::MANIFEST)) {
                    $entries[$module] = $this->readEntry($module, $root, $scanOnlyModules);
                } elseif ($scanOnlyModules && $this->file->search('hyva_*.xml', $root . '/view/adminhtml/layout')) {
                    $root = (string) $this->file->getRealPath($root);
                    $entries[$module] = new Entry($module, $root, null, null, $this->conventionalScan($root), []);
                }
            } catch (Throwable $exception) {
                $this->logger->warning('Invalid Hyvä Admin style manifest for ' . $module, [
                    'exception' => $exception,
                ]);
            }
        }

        if (isset($entries[self::HOST])) {
            $entries = [self::HOST => $entries[self::HOST]] + $entries;
        }

        return $this->entries[(int) $scanOnlyModules] = $entries;
    }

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
        $this->entries = [];
    }

    public function fingerprint(string $theme = ThemeSources::BASE, bool $refresh = false): ?string
    {
        if ($refresh) {
            $this->entries = [];
        }
        $entries = $this->sources($theme);
        if (!isset($entries[self::HOST])) {
            return null;
        }

        try {
            $hashes = [];
            foreach ($entries as $module => $entry) {
                $hashes[$module] = $this->hashInputs($entry);
            }
        } catch (Throwable $exception) {
            $this->logger->warning('Unable to fingerprint Hyvä Admin styles', ['exception' => $exception]);
            return null;
        }

        return hash('sha256', json_encode([self::SCHEMA, $theme, $hashes], JSON_THROW_ON_ERROR));
    }

    private function readEntry(string $module, string $root, bool $discover): Entry
    {
        $root = (string) $this->file->getRealPath($root);
        $manifest = json_decode(
            $this->file->fileGetContents($root . '/' . self::MANIFEST),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        if (($manifest['schema'] ?? null) !== self::SCHEMA
            || !is_array($manifest['scan'] ?? null)
            || !is_array($manifest['inputs'] ?? null)
            || !array_is_list($manifest['scan'])
            || !array_is_list($manifest['inputs'])
        ) {
            throw new InvalidArgumentException('Expected a schema 1 manifest with scan and inputs arrays.');
        }

        $asset = $this->relativePath($manifest['asset'] ?? null);
        $source = $this->relativePath($manifest['source'] ?? null);
        if (!str_starts_with($asset, 'css/') || !str_ends_with($asset, '.css')
            || !str_ends_with($source, '.css')
        ) {
            throw new InvalidArgumentException('Expected a CSS source and an asset in view/adminhtml/web/css.');
        }

        $this->existingPath($root, 'view/adminhtml/web/' . $asset, true);
        $scan = array_map($this->relativePath(...), $manifest['scan']);
        if ($discover) {
            foreach ($this->conventionalScan($root) as $candidate) {
                foreach ($scan as $declared) {
                    if ($candidate === $declared || str_starts_with($declared, $candidate . '/')
                        || str_starts_with($candidate, $declared . '/')) {
                        continue 2;
                    }
                }
                $scan[] = $candidate;
            }
        }
        return new Entry(
            $module,
            $root,
            $source,
            $asset,
            array_values(array_unique($scan)),
            array_map($this->relativePath(...), $manifest['inputs'])
        );
    }

    private function conventionalScan(string $root): array
    {
        $paths = ['view/adminhtml/layout', 'view/adminhtml/templates', 'view/adminhtml/ui_component'];
        return array_values(array_filter(
            $paths,
            fn (string $path): bool => $this->file->isDirectory($root . '/' . $path)
        ));
    }

    private function relativePath(mixed $path): string
    {
        if (!is_string($path) || !preg_match('~^[\w.-]+(?:/[\w.-]+)*$~D', $path)
            || array_intersect(explode('/', $path), ['.', '..'])
        ) {
            throw new InvalidArgumentException('Style manifest paths must be relative to the module.');
        }

        return $path;
    }

    private function existingPath(string $root, string $relative, bool $requireFile): string
    {
        $path = $this->file->getRealPath($root . '/' . $relative);
        if ($path === false || !str_starts_with($path, $root . '/') || ($requireFile && !$this->file->isFile($path))) {
            throw new InvalidArgumentException('Missing module style input ' . $relative);
        }

        return $path;
    }

    private function hashInputs(Entry $entry): array
    {
        $inputs = [];
        $files = $entry->asset === null
            ? []
            : [self::MANIFEST, $entry->source, 'view/adminhtml/web/' . $entry->asset, ...$entry->inputs];
        foreach ($files as $relative) {
            $inputs[$relative] = $this->hashFile($this->existingPath($entry->root, $relative, true));
        }

        foreach ($entry->scan as $relative) {
            $path = $this->existingPath($entry->root, $relative, false);
            if ($this->file->isFile($path)) {
                $inputs[$relative] = $this->hashFile($path);
                continue;
            }

            $directory = new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS);
            foreach (new RecursiveIteratorIterator($directory) as $file) {
                if ($file->isFile() && !$file->isLink()) {
                    $filePath = $file->getPathname();
                    $name = substr($filePath, strlen($path) + 1);
                    $inputs[$relative . '/' . $name] = $this->hashFile($filePath);
                }
            }
        }

        ksort($inputs);
        return $inputs;
    }

    private function hashFile(string $path): string
    {
        return hash('sha256', $this->file->fileGetContents($path));
    }
}
