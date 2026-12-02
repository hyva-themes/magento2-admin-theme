<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Style;

use Hyva\TwPhp\V4\Compiler;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File as FileDriver;
use Magento\Framework\Shell;

class Builder
{
    public function __construct(
        private readonly Registry $registry,
        private readonly Aggregate $aggregate,
        private readonly Filesystem $filesystem,
        private readonly Shell $shell,
        private readonly FileDriver $fileDriver
    ) {
    }

    public function build(bool $install, ?string $engine = null, string $theme = ThemeSources::BASE): string
    {
        $engine ??= $install ? 'node' : 'php';
        if (!in_array($engine, ['php', 'node'], true) || ($install && $engine !== 'node')) {
            throw new LocalizedException(__('Use --engine=php or --engine=node. --install is available with Node.'));
        }
        $fingerprint = $this->registry->fingerprint($theme);
        if ($fingerprint === null) {
            throw new LocalizedException(__('The host or a registered Admin style source is unavailable.'));
        }

        $entries = $this->registry->sources($theme);
        $host = $entries[Registry::HOST];
        $compilerDirectory = $this->fileDriver->getParentDirectory($host->root . '/' . $host->source);
        $var = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_DIR);
        $build = 'hyva-admin/styles/' . bin2hex(random_bytes(12));
        try {
            $input = $build . '/input.css';
            $var->writeFile($input, $this->createSource($entries));
            if ($engine === 'php') {
                $compiler = new Compiler([
                    'base' => $compilerDirectory,
                    'input' => $var->getAbsolutePath($input),
                    'node' => false,
                ]);
                $css = $compiler->build(null, null, true);
            } else {
                if ($install) {
                    $this->shell->execute('npm --prefix %s ci --ignore-scripts 2>&1', [$compilerDirectory]);
                }
                if (!$this->fileDriver->isFile($compilerDirectory . '/node_modules/tailwindcss/package.json')) {
                    throw new LocalizedException(__('Install the locked Node dependencies with --engine=node --install.'));
                }
                $output = $build . '/styles.css';
                $this->shell->execute('node %s --aggregate %s %s 2>&1', [
                    $compilerDirectory . '/build.mjs',
                    $var->getAbsolutePath($input),
                    $var->getAbsolutePath($output),
                ]);
                $css = $var->readFile($output);
            }
            if ($css === '' || $this->registry->fingerprint($theme, true) !== $fingerprint) {
                throw new LocalizedException(__('Admin styles could not be compiled from stable inputs.'));
            }

            return $this->aggregate->publish($fingerprint, $css, $engine, $theme);
        } finally {
            if ($var->isDirectory($build)) {
                $var->delete($build);
            }
        }
    }

    /** @param array<string, Entry> $entries */
    private function createSource(array $entries): string
    {
        $imports = $scan = [];
        foreach ($entries as $entry) {
            if ($entry->source !== null) {
                $imports[] = '@import ' . $this->quotePath($entry->root . '/' . $entry->source) . ';';
            }
            foreach ($entry->scan as $path) {
                $scan[] = '@source ' . $this->quotePath($entry->root . '/' . $path) . ';';
            }
        }

        return implode("\n", [...$imports, ...$scan]) . "\n";
    }

    private function quotePath(string $path): string
    {
        return json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }
}
