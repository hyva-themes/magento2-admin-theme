<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Api\Data\ProductCustomOptionInterface;
use Magento\Catalog\Model\Product\Option\UrlBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Wishlist\Model\Item as WishlistItem;

class OrderFileOptions
{
    private const DOWNLOAD = 'sales/download/downloadCustomOption';

    public function __construct(
        private readonly Json $json,
        private readonly UrlBuilder $urls
    ) {
    }

    public function download(array $option): ?array
    {
        if (($option['option_type'] ?? null) !== 'file' || empty($option['custom_view'])) {
            return null;
        }
        $file = $option['option_value'] ?? null;
        try {
            $file = is_string($file) ? $this->json->unserialize($file) : $file;
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!is_array($file) || !is_array($file['url'] ?? null) || ($file['url']['route'] ?? null) !== self::DOWNLOAD) {
            return null;
        }

        $params = $file['url']['params'] ?? null;
        $title = $file['title'] ?? null;
        if (!is_array($params) || count($params) !== 2 || !is_string($title) || $title === ''
            || (!is_string($params['id'] ?? null) && !is_int($params['id'] ?? null))
            || !filter_var($params['id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
            || !is_string($params['key'] ?? null) || !preg_match('/\A[a-f0-9]{20}\z/', $params['key'])
            || $params['key'] !== ($file['secret_key'] ?? null)
        ) {
            return null;
        }

        $width = $file['width'] ?? null;
        $height = $file['height'] ?? null;
        return [
            'value' => $title,
            'url' => $this->urls->getUrl(self::DOWNLOAD, ['id' => (int) $params['id'], 'key' => $params['key']]),
            'dimensions' => is_numeric($width) && is_numeric($height) && $width > 0 && $height > 0
                ? (string) __('%1 x %2 px.', $width, $height) : '',
        ];
    }

    public function prepare(ProductCustomOptionInterface $option, mixed $saved): ?array
    {
        $title = '';
        if ($saved !== null && $saved !== [] && $saved !== '') {
            $title = is_array($saved) ? ($saved['title'] ?? null) : null;
            if (!is_string($title) || $title === '') {
                return null;
            }
        }
        preg_match_all('/[a-z0-9]+/i', (string) $option->getFileExtension(), $extensions);

        return [
            'name' => $title,
            'extensions' => array_unique(array_map('strtolower', $extensions[0])),
            'width' => (int) $option->getImageSizeX(),
            'height' => (int) $option->getImageSizeY(),
        ];
    }

    public function wishlistFiles(array $options, WishlistItem $item, DataObject $request): ?array
    {
        $selected = (array) $request->getOptions();
        $files = [];
        foreach ($options as $option) {
            if ($option->getType() !== ProductCustomOptionInterface::OPTION_TYPE_FILE) {
                continue;
            }
            $id = $option->getOptionId();
            $saved = $selected[$id] ?? null;
            $stored = $item->getOptionByCode('option_' . $id)?->getValue();
            if ($stored === null && in_array($saved, [null, '', []], true)) {
                continue;
            }
            if (!is_string($stored) || !($file = $this->savedFile($stored))
                || $file !== $this->savedFile($saved)
            ) {
                return null;
            }
            $files[$id] = $stored;
        }
        return $files;
    }

    public function savedFile(mixed $value): ?array
    {
        try {
            $value = is_string($value) ? $this->json->unserialize($value) : $value;
        } catch (\InvalidArgumentException) {
            return null;
        }
        if (!is_array($value)) {
            return null;
        }
        unset($value['url']);
        if (array_diff(array_keys($value), [
            'type', 'title', 'quote_path', 'order_path', 'fullpath', 'size', 'width', 'height', 'secret_key',
        ]) || array_filter($value, static fn (mixed $field): bool => $field !== null && !is_scalar($field))) {
            return null;
        }
        foreach (['title', 'quote_path', 'order_path', 'secret_key'] as $field) {
            if (!is_string($value[$field] ?? null) || $value[$field] === '') {
                return null;
            }
        }
        if (!preg_match('/\A[a-f0-9]{20}\z/', $value['secret_key'])) {
            return null;
        }
        ksort($value);
        return $value;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The order template and transfer plugin share Magento’s input naming.
    public static function inputName(int $optionId, ?int $itemId = null): string
    {
        return ($itemId === null ? '' : "item_{$itemId}_") . "options_{$optionId}_file";
    }

    public function payload(array $options, array $uploads, mixed $removals, ?int $itemId): array
    {
        $fileOptions = array_filter($options, static fn (array $option): bool => isset($option['file']));
        if (!is_array($removals) || array_diff_key($removals, $fileOptions)) {
            throw new InputException(__('The available file options changed. Open the configuration again.'));
        }

        $payload = [];
        $hasFileParts = (bool) $uploads;
        foreach ($fileOptions as $id => $option) {
            $input = self::inputName((int) $id, $itemId);
            $action = self::inputName((int) $id) . '_action';
            $upload = $uploads[$input] ?? null;
            unset($uploads[$input]);
            if ($hasFileParts && !is_array($upload)) {
                throw new InputException(__('The available file options changed. Open the configuration again.'));
            }
            $hasUpload = $upload !== null && ($upload['error'] ?? null) !== UPLOAD_ERR_NO_FILE;
            $remove = $removals[$id] ?? null;
            $saved = $option['file']['name'] !== '';
            if ($remove !== null && ($remove !== '1' || !$saved || $option['required'] || $hasUpload)) {
                throw new InputException(__('Select one file action for %1.', $option['label']));
            }
            if ($hasUpload) {
                if (($upload['error'] ?? null) !== UPLOAD_ERR_OK) {
                    throw new InputException(__('The file for %1 could not be uploaded.', $option['label']));
                }
                $payload[$action] = 'save_new';
            } elseif ($saved && !$remove) {
                $payload[$action] = 'save_old';
            } elseif ($option['required']) {
                throw new InputException(__('Choose a file for %1.', $option['label']));
            }
        }
        if ($uploads) {
            throw new InputException(__('The available file options changed. Open the configuration again.'));
        }
        return $payload;
    }
}
