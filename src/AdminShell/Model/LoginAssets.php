<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\State;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Filesystem\Io\File as FileIo;
use Magento\Framework\Module\Dir;
use Magento\Framework\Module\Dir\Reader;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\View\Asset\Repository;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The stylesheet, script, fonts and favicon of the sign-in, password and two-step verification pages.
 *
 * They are plain files copied to the root of pub/static (`/static/version…/styles.css`), so the pages load nothing
 * from a theme or module path. The comments at the top of the stylesheet and script (licence and notes) are left
 * out of the copy.
 * Static-content deployment publishes them; a page publishes any that are missing (and, outside production mode,
 * any that changed) before it links them.
 */
class LoginAssets implements ResetAfterRequestInterface
{
    public const STYLESHEET = 'styles.css';
    public const SCRIPT = 'scripts.js';
    public const FONT = 'inter-latin.woff2';
    public const FAVICON = 'favicon.ico';
    private const MODULE = 'Hyva_AdminShell';
    /** Published name => source file in the module's view/adminhtml directory (or another module's, as Module::path). */
    private const FILES = [
        self::STYLESHEET => 'login/styles.css',
        self::SCRIPT => 'login/scripts.js',
        self::FONT => 'web/fonts/inter-hum-latin.woff2',
        'inter-latin-ext.woff2' => 'web/fonts/inter-hum-latin-ext.woff2',
        // Magento's own admin favicon, so the browser doesn't fall back to /favicon.ico on the storefront.
        self::FAVICON => 'Magento_Theme::web/favicon.ico',
    ];

    private bool $checked = false;

    public function __construct(
        private readonly Reader $modules,
        private readonly Filesystem $filesystem,
        private readonly File $file,
        private readonly Repository $assets,
        private readonly State $state,
        private readonly LoggerInterface $logger,
        private readonly FileIo $fileIo
    ) {
    }

    /** The versioned static URL of a published file, publishing the files first when needed. */
    public function getUrl(string $name): string
    {
        if (!isset(self::FILES[$name])) {
            throw new \InvalidArgumentException('Unknown sign-in asset ' . $name);
        }
        if (!$this->checked) {
            $this->checked = true;
            try {
                $this->publish($this->state->getMode() === State::MODE_PRODUCTION);
            } catch (Throwable $exception) {
                $this->logger->error('The sign-in page assets could not be published.', ['exception' => $exception]);
            }
        }

        return $this->assets->createArbitrary($name, '')->getUrl();
    }

    /**
     * Copy the files to pub/static.
     *
     * @param bool $missingOnly leave existing files alone (production, where deployment publishes them)
     * @throws FileSystemException
     */
    public function publish(bool $missingOnly = false): void
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::STATIC_VIEW);
        foreach (self::FILES as $name => $path) {
            if ($missingOnly && $directory->isFile($name)) {
                continue;
            }
            [$module, $path] = str_contains($path, '::') ? explode('::', $path, 2) : [self::MODULE, $path];
            $contents = $this->file->fileGetContents(
                $this->modules->getModuleDir(Dir::MODULE_VIEW_DIR, $module) . '/adminhtml/' . $path
            );
            if (in_array($this->fileIo->getPathInfo($name)['extension'] ?? '', ['css', 'js'], true)) {
                $contents = (string) preg_replace('~\A(?:\s*/\*.*?\*/)+\s*~s', '', $contents);
            }
            if (!$directory->isFile($name) || $directory->readFile($name) !== $contents) {
                $this->write($directory, $name, $contents);
            }
        }
    }

    public function _resetState(): void
    {
        $this->checked = false;
    }

    private function write(WriteInterface $directory, string $name, string $contents): void
    {
        $temporary = '.' . bin2hex(random_bytes(12)) . '.tmp';
        try {
            if ($directory->writeFile($temporary, $contents) !== strlen($contents)) {
                throw new FileSystemException(__('Unable to write %1.', $name));
            }
            $directory->renameFile($temporary, $name);
        } finally {
            if ($directory->isFile($temporary)) {
                $directory->delete($temporary);
            }
        }
    }
}
