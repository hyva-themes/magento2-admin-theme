<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\ViewModel;

use Laminas\Uri\Uri;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Image\AdapterFactory;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

class GridThumbnail implements ArgumentInterface
{
    private const SIZE = 96;
    private const CACHE = 'hyva-admin/grid/';

    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly Filesystem $filesystem,
        private readonly AdapterFactory $images
    ) {
    }

    public function url(string $src): string
    {
        $base = $this->stores->getStore()->getBaseUrl(UrlInterface::URL_TYPE_MEDIA);
        $prefix = str_starts_with($src, '/') ? (new Uri($base))->getPath() : $base;
        if (!$prefix || !str_ends_with($prefix, '/') || !str_starts_with($src, $prefix)) {
            return $src;
        }
        $path = urldecode(str_replace('+', '%2B', substr($src, strlen($prefix))));
        if (!preg_match('~\.(jpe?g|png|gif|webp)\z~i', $path, $match)
            || preg_match('~(?:^|/)[./]|[\x00-\x1f\x7f\\\\:?#]~', $path)
            || preg_match('~^(?:customer|downloadable|import|custom_options|tmp)/~i', $path)
            || str_starts_with($path, self::CACHE)
        ) {
            return $src;
        }

        try {
            $media = $this->filesystem->getDirectoryWrite(DirectoryList::MEDIA);
            $driver = $media->getDriver();
            $root = $driver->getRealPath($media->getAbsolutePath());
            $file = $driver->getRealPath($media->getAbsolutePath($path));
            if (!$root || $file !== rtrim($root, '/') . '/' . $path || !$driver->isFile($file)) {
                return $src;
            }
            $stat = $driver->stat($file);
            $hash = hash('sha256', implode('|', [$path, $stat['mtime'], $stat['size'], self::SIZE]));
            $thumb = self::CACHE . substr($hash, 0, 2) . '/' . $hash . '.' . strtolower($match[1]);
            if (!$media->isFile($thumb)) {
                $size = getimagesizefromstring($media->readFile($path));
                if (!$size || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)
                    || max($size[0], $size[1]) <= self::SIZE
                ) {
                    return $src;
                }
                $image = $this->images->create();
                $image->open($file);
                $image->keepAspectRatio(true);
                $image->keepFrame(false);
                $image->keepTransparency(true);
                $image->resize(self::SIZE, self::SIZE);
                $image->save($media->getAbsolutePath($thumb));
            }
            return $base . $thumb;
        } catch (\Exception) {
            return $src;
        }
    }
}
