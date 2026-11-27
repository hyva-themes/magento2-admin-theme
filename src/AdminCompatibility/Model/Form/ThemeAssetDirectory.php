<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\App\Area;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\Url\DecoderInterface;
use Magento\Framework\Url\EncoderInterface;
use Magento\Framework\View\Design\Theme\Customization\Path;
use Magento\Framework\View\Design\Theme\FlyweightFactory;
use Magento\Theme\Helper\Storage as StorageHelper;
use Magento\Theme\Model\Theme;
use Magento\Theme\Model\Wysiwyg\Storage;

class ThemeAssetDirectory
{
    public const PARAM = 'hyva_theme_assets';

    private readonly WriteInterface $media;
    private string $root = '';
    private string $path = '';
    private array $folders = [];
    private bool $upload = false;

    public function __construct(
        private readonly File $fileIo,
        Filesystem $filesystem,
        private readonly FlyweightFactory $themes,
        private readonly DecoderInterface $decoder,
        private readonly EncoderInterface $encoder
    ) {
        $this->media = $filesystem->getDirectoryWrite(DirectoryList::MEDIA);
    }

    public function select(RequestInterface $request, bool $upload): bool
    {
        $id = $request->getParam(StorageHelper::PARAM_THEME_ID);
        $type = $request->getParam(StorageHelper::PARAM_CONTENT_TYPE);
        $node = $request->getParam(StorageHelper::PARAM_NODE, StorageHelper::NODE_ROOT);
        if ((!is_string($id) && !is_int($id)) || !ctype_digit((string) $id) || (int) $id < 1
            || !in_array($type, [Storage::TYPE_IMAGE, Storage::TYPE_FONT], true) || !is_string($node)
        ) {
            return false;
        }
        $theme = $this->themes->create((int) $id);
        if (!$theme instanceof Theme || (int) $theme->getId() !== (int) $id || $theme->getArea() !== Area::AREA_FRONTEND
            || !$theme->isVirtual() || !$theme->isEditable()
        ) {
            return false;
        }

        $root = implode('/', [Path::DIR_NAME, (int) $id, $type]);
        $folders = [];
        if ($node !== StorageHelper::NODE_ROOT) {
            $decoded = $this->decoder->decode($node);
            if ($decoded === '' || $node !== $this->encoder->encode($decoded) || $decoded[0] !== '/') {
                return false;
            }
            $folders = explode('/', substr($decoded, 1));
            foreach ($folders as $folder) {
                if (!$this->isFolderName($folder)) {
                    return false;
                }
            }
        }
        $path = implode('/', [$root, ...$folders]);
        if (!$this->withoutLinks($path) || ($folders && !$this->media->isDirectory($path))) {
            return false;
        }

        $this->root = $root;
        $this->path = $path;
        $this->folders = $folders;
        $this->upload = $upload;
        return true;
    }

    public function isFolderName(mixed $name): bool
    {
        return is_string($name) && (bool) preg_match('/\A[a-z0-9_-]+\z/i', $name);
    }

    public function root(): string
    {
        return $this->root;
    }

    public function storagePath(): string
    {
        return $this->upload ? $this->media->getAbsolutePath($this->path) : $this->path;
    }

    public function writable(): bool
    {
        return (!$this->folders || $this->media->isWritable($this->path))
            && (!$this->upload || $this->isSafeDirectory($this->path . '/' . Storage::THUMBNAIL_DIRECTORY));
    }

    public function allowFolderDeletion(): bool
    {
        return $this->folders && $this->isSafeDirectory($this->path);
    }

    public function file(mixed $name, bool $encoded = true): ?string
    {
        if (!is_string($name) || $name === '') {
            return null;
        }
        $file = $encoded ? $this->decoder->decode($name) : $name;
        if (!preg_match('~\A[^/\\\\\x00-\x1f\x7f]+\z~D', $file) || $file === '.' || $file === '..'
            || ($encoded && $name !== $this->encoder->encode($file))
        ) {
            return null;
        }
        $path = $this->path . '/' . $file;
        return $this->withoutLinks($path) && $this->media->isFile($path) ? $file : null;
    }

    public function hasThumbnail(string $file): bool
    {
        $path = $this->path . '/' . Storage::THUMBNAIL_DIRECTORY . '/' . $file;
        return $this->withoutLinks($path) && $this->media->isFile($path);
    }

    public function allowRemoval(string $file): bool
    {
        $path = $this->path . '/' . Storage::THUMBNAIL_DIRECTORY . '/' . $file;
        return $this->withoutLinks($path) && !$this->media->isDirectory($path);
    }

    public function entries(array $extensions): array
    {
        $folders = [];
        $files = [];
        foreach ($this->media->read($this->path) as $entry) {
            $fileInfo = $this->fileIo->getPathInfo($entry);
            $name = $fileInfo['basename'];
            if (($node = $this->child($name)) !== null) {
                $folders[] = ['name' => $name, 'node' => $node];
            } elseif (in_array(strtolower($fileInfo['extension'] ?? ''), $extensions, true)
                && $this->file($name, false) !== null
            ) {
                $files[] = ['name' => $name, 'id' => $this->encoder->encode($name)];
            }
        }
        return ['folders' => $folders, 'files' => $files];
    }

    public function breadcrumbs(): array
    {
        $items = [['name' => (string) __('Root'), 'node' => StorageHelper::NODE_ROOT]];
        $segments = [];
        foreach ($this->folders as $folder) {
            $segments[] = $folder;
            $items[] = ['name' => $folder, 'node' => $this->encode($segments)];
        }
        return $items;
    }

    private function encode(array $segments): string
    {
        return $this->encoder->encode('/' . implode('/', $segments));
    }

    private function child(string $name): ?string
    {
        if (!$this->isFolderName($name)) {
            return null;
        }
        $path = $this->path . '/' . $name;
        return $this->withoutLinks($path) && $this->media->isDirectory($path)
            ? $this->encode([...$this->folders, $name]) : null;
    }

    private function withoutLinks(string $path): bool
    {
        $prefix = '';
        foreach (explode('/', $path) as $segment) {
            $prefix = ltrim($prefix . '/' . $segment, '/');
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Reject symbolic links, including broken links.
            if (is_link($this->media->getAbsolutePath($prefix))) {
                return false;
            }
        }
        return true;
    }

    private function isSafeDirectory(string $path): bool
    {
        if (!$this->withoutLinks($path)) {
            return false;
        }
        if (!$this->media->isDirectory($path)) {
            return !$this->media->isExist($path);
        }
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->media->getAbsolutePath($path), \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isLink()) {
                return false;
            }
        }
        return true;
    }
}
