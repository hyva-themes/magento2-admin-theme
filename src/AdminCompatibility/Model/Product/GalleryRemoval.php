<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product\Media\Config;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\Write;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File;
use Psr\Log\LoggerInterface;

class GalleryRemoval
{
    private array $protected = [];
    private array $pending = [];

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly Config $media,
        private readonly Gallery $gallery,
        private readonly LoggerInterface $logger
    ) {
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The filesystem wrapper calls this check without constructing the gallery service.
    public static function isLocal(WriteInterface $directory): bool
    {
        return $directory::class === Write::class && $directory->getDriver()::class === File::class;
    }

    public function supports(array $images): bool
    {
        return $this->paths($images) !== null;
    }

    public function protect(array $images): bool
    {
        $removed = array_filter($images, static fn (array $image): bool => $image['removed'] === '1');
        if (!$removed) {
            return true;
        }
        $paths = $this->paths($removed);
        if ($paths === null || $this->gallery->getConnection()->getTransactionLevel() > 0) {
            return false;
        }
        $this->protected = $paths;
        return true;
    }

    public function defer(string $path): bool
    {
        $file = $this->protected[$path] ?? null;
        if ($file === null) {
            return false;
        }
        $this->pending[$file] = true;
        return true;
    }

    public function finish(): void
    {
        $pending = $this->pending;
        $this->protected = $this->pending = [];
        foreach (array_keys($pending) as $file) {
            try {
                if ($this->gallery->getConnection()->getTransactionLevel() === 0
                    && $this->gallery->countImageUses($file) === 0
                ) {
                    $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA)->delete($this->media->getMediaPath($file));
                }
            } catch (\Exception $error) {
                $this->logger->warning('Cannot remove an unused product image after Magento Save.', ['exception' => $error]);
            }
        }
    }

    private function paths(array $images): ?array
    {
        $directory = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
        if (!self::isLocal($directory)) {
            return null;
        }
        $paths = [];
        foreach ($images as $image) {
            $file = $image['file'] ?? null;
            if (!is_string($file) || !preg_match('~\A/(?:[a-z0-9_-]+/)*[a-z0-9_-][a-z0-9_.-]*\z~i', $file)) {
                return null;
            }
            $paths[$directory->getAbsolutePath($this->media->getMediaPath($file))] = $file;
        }
        return $paths;
    }
}
