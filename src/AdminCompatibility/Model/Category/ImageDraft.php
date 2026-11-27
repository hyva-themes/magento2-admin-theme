<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\FileInfo;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Io\File;

class ImageDraft
{
    public const FLAG = 'hyva_admin_category_image';
    private const TEMP_DIRECTORY = 'catalog/tmp/category/';

    public function __construct(
        private readonly Filesystem $filesystem,
        private readonly File $fileIo
    ) {
    }

    public function restore(array $field, array $data): ?array
    {
        $item = $this->item($data);
        if ($item === null || $field['readOnly']) {
            return null;
        }

        $base = rtrim($field['mediaUrl'], '/') . '/';
        $pending = isset($item['tmp_name']);
        $relative = $pending
            ? self::TEMP_DIRECTORY . $item['name']
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
            : $this->mediaPath($item['url'], (string) parse_url($base, PHP_URL_PATH));
        if ($relative === null || !in_array(strtolower($this->fileIo->getPathInfo($relative)['extension'] ?? ''), $field['extensions'], true)
            || !$this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($relative)
        ) {
            return null;
        }

        $preview = $base . implode('/', array_map('rawurlencode', explode('/', $relative)));
        if ($pending) {
            $item['url'] = $preview;
        }
        $field['draftFields'] = $item;
        $field['preview'] = ['name' => $this->fileIo->getPathInfo($relative)['basename'], 'url' => $preview, 'mediaPath' => $relative];

        return $field;
    }

    public function relocated(Category $category, array $data): ?array
    {
        $item = $this->item($data);
        $result = $category->getData('_additional_data_image')[0] ?? null;
        $path = $category->getData('image');
        if ($item === null || !isset($item['tmp_name']) || !is_string($path) || !is_array($result)
            || ($result['tmp_name'] ?? null) !== $item['tmp_name']
            || ($result['name'] ?? null) !== $path || ($result['url'] ?? null) !== $path
        ) {
            return null;
        }

        // The URL rewrite transaction can fail after Magento moves the uploaded file.
        $relative = $this->mediaPath($path);
        if ($relative === null || !str_starts_with($relative, ltrim(FileInfo::ENTITY_MEDIA_PATH, '/') . '/')
            || !$this->filesystem->getDirectoryRead(DirectoryList::MEDIA)->isFile($relative)
        ) {
            return null;
        }

        return [['name' => $this->fileIo->getPathInfo($relative)['basename'], 'url' => $path]];
    }

    private function item(array $data): ?array
    {
        $item = $data[0] ?? null;
        if (array_keys($data) !== [0] || !is_array($item) || array_diff(array_keys($item), ['name', 'url', 'tmp_name'])
            || !is_string($item['name'] ?? null) || !is_string($item['url'] ?? null)
            || !preg_match('~\A[^/\\\\\x00-\x1f\x7f]{1,255}\z~D', $item['name'])
            || $item['name'] === '.' || $item['name'] === '..' || strlen($item['url']) > 2048
            || (array_key_exists('tmp_name', $item) && (!is_string($item['tmp_name']) || strlen($item['tmp_name']) > 1024))
        ) {
            return null;
        }

        return $item;
    }

    private function mediaPath(string $url, string $publicPrefix = ''): ?string
    {
        $base = '/' . trim($this->filesystem->getUri(DirectoryList::MEDIA), '/') . '/';
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
        $path = parse_url($url, PHP_URL_PATH);
        if ($url !== $path || !str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }
        foreach (array_filter([$base, $publicPrefix]) as $prefix) {
            if (!str_starts_with($path, $prefix) || !str_ends_with($prefix, '/')) {
                continue;
            }
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep literal plus signs in encoded data.
            $relative = rawurldecode(substr($path, strlen($prefix)));
            if (preg_match('~(?:\A|/)\.{1,2}(?:/|\z)|[\\\\%\x00-\x1f\x7f]~', $relative)
                || in_array('', explode('/', $relative), true)
            ) {
                return null;
            }
            return $relative;
        }

        return null;
    }
}
