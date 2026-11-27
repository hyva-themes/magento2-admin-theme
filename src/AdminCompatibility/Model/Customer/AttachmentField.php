<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Magento\Customer\Api\MetadataInterface;
use Magento\Framework\Filesystem\Directory\ReadInterface;

class AttachmentField
{
    public const TYPE = 'fileUploader';
    public const UPLOAD_ROUTE = 'customer/file/customer_upload';
    public const ADDRESS_UPLOAD_ROUTE = 'customer/file/address_upload';

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared attachment value helper.
    public static function codes(MetadataInterface $metadata, string $form = 'adminhtml_customer'): array
    {
        $codes = [];
        foreach ($metadata->getAttributes($form) as $attribute) {
            if (in_array($attribute->getFrontendInput(), ['file', 'image'], true)) {
                $codes[] = $attribute->getAttributeCode();
            }
        }
        sort($codes);
        return $codes;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared attachment value helper.
    public static function prepare(array $config, mixed $value, string $uploadUrl, bool $address = false): ?array
    {
        $size = $config['maxFileSize'] ?? null;
        $extensions = $config['allowedExtensions'] ?? '';
        if (($config['component'] ?? null) !== 'Magento_Ui/js/form/element/file-uploader'
            || ($config['template'] ?? null) !== 'ui/form/element/uploader/uploader'
            || !empty($config['isMultipleFiles'])
            || ($config['uploaderConfig'] ?? null) !== ['url' => $uploadUrl]
            || !is_int($size) || $size < 1 || !is_string($extensions)
            || !preg_match('/\A(?:[a-z0-9]+(?: [a-z0-9]+)*)?\z/', $extensions)
            || !is_array($config['validation'] ?? [])
            || array_diff(array_keys($config['validation'] ?? []), ['required-entry', 'max_file_size', 'file_extensions'])
            || array_filter(array_intersect_key($config, array_fill_keys([
                'imports', 'exports', 'listens', 'links', 'switcherConfig', 'service', 'deps',
            ], true)))
        ) {
            return null;
        }

        $value ??= [];
        $reselect = is_array($value) && !empty($value['reselect']);
        $value = $reselect ? $value['existing'] : $value;
        if (!is_array($value) || !array_is_list($value) || count($value) > 1) {
            return null;
        }
        $file = $value[0] ?? [];
        $base = explode('/' . ($address ? self::ADDRESS_UPLOAD_ROUTE : self::UPLOAD_ROUTE), $uploadUrl, 2)[0];
        $view = $base . '/customer/' . ($address ? 'address' : 'index') . '/viewfile/';
        if ($file && (!is_array($file) || !self::path($file['file'] ?? null)
            || !is_string($file['name'] ?? null) || str_contains($file['name'], '/')
            || !str_ends_with('/' . $file['file'], '/' . $file['name'])
            || !is_string($file['url'] ?? null)
            || !preg_match('~\A' . preg_quote($view, '~') . '(?:file|image)/[a-zA-Z0-9_\~-]+/key/[a-f0-9]{64}/\z~', $file['url'])
        )) {
            return null;
        }

        return [
            'upload' => $uploadUrl,
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
            'viewPath' => (string) parse_url($view, PHP_URL_PATH),
            'extensions' => $extensions === '' ? [] : explode(' ', $extensions),
            'size' => $size,
            'file' => $file,
            'reselect' => $reselect,
        ];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared attachment value helper.
    public static function postedPath(mixed $value): ?string
    {
        if (is_array($value)) {
            $value = array_keys($value) === [0] && is_array($value[0]) && array_keys($value[0]) === ['file']
                ? $value[0]['file'] : null;
        }
        return $value === '' || self::path($value) ? (string) $value : null;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared attachment value helper.
    public static function path(mixed $path): bool
    {
        return is_string($path) && strlen($path) <= 255 && !str_contains($path, '..')
            && (bool) preg_match('~\A/?(?:[a-zA-Z0-9_.-]+/)*[a-zA-Z0-9_.-]+\z~', $path);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared attachment value helper.
    public static function storedPath(ReadInterface $media, string $root, mixed $file): string
    {
        return self::path($file) && $media->isFile($root . '/' . ltrim($file, '/')) ? $file : '';
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared attachment value helper.
    public static function available(ReadInterface $media, string $root, mixed $item, string $current): bool
    {
        $path = $item === '' || is_array($item) ? self::postedPath($item) : null;
        $name = ltrim($path ?? '', '/');
        return $path !== null && ($path === '' || $path === $current || (
            !str_contains($name, '/') && $media->isFile($root . '/tmp/' . $name)
        ));
    }
}
