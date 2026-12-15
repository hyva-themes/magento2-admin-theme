<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\Attribute\Backend\Image as ImageBackend;
use Magento\Catalog\Model\Category\FileInfo;
use Magento\Catalog\Model\Category\Image;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\UrlInterface as MediaUrl;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Ui\Component\Form\Field;

class ImageField
{
    private const NAME = 'image';

    public function __construct(
        private readonly File $fileIo,
        private readonly ScopeOverriddenValue $overriddenValues,
        private readonly CategoryRepositoryInterface $categories,
        private readonly Image $images,
        private readonly FileInfo $files,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function prepare(UiComponentInterface $form, array $record, Category $category): ?array
    {
        $content = $form->getChildComponents()['content'] ?? null;
        $image = $content?->getChildComponents()[self::NAME] ?? null;
        $config = $image?->getData('config') ?? [];
        if (!$image || !empty($config['componentDisabled']) || !($config['visible'] ?? true)
            || !($content->getData('config/visible') ?? true) || $content->getData('config/componentDisabled')
        ) {
            return [];
        }

        $attribute = $category->getResource()->getAttribute(self::NAME);
        $backend = $attribute ? $attribute->getBackend() : null;
        $value = $category->getData(self::NAME);
        $upload = $config['uploaderConfig'] ?? [];
        $service = $config['service']['template'] ?? null;
        $initialFolder = $config['initialMediaGalleryOpenSubpath'] ?? '';
        if (!in_array($image::class, [Field::class, Field::class . '\\Interceptor'], true) || $image->getChildComponents()
            || ($config['formElement'] ?? '') !== 'imageUploader'
            || ($config['component'] ?? '') !== 'Magento_Ui/js/form/element/image-uploader'
            || ($config['elementTmpl'] ?? '') !== 'ui/form/element/uploader/image'
            || ($config['template'] ?? '') !== 'ui/form/element/uploader/image'
            || ($config['dataScope'] ?? '') !== self::NAME || ($config['source'] ?? '') !== 'category'
            || !$backend || !in_array($backend::class, [ImageBackend::class, ImageBackend::class . '\\Interceptor'], true)
            || ($value !== null && !is_string($value))
            || !is_array($upload) || array_keys($upload) !== ['url'] || !is_string($upload['url'])
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep PHP path and origin parsing for Magento URLs.
            || !str_contains((string) parse_url($upload['url'], PHP_URL_PATH), '/catalog/category_image/upload/')
            || ($service !== null && $service !== 'ui/form/element/helper/service')
            || !empty($config['required']) || !empty($config['isMultipleFiles'])
            || !is_string($initialFolder) || strlen($initialFolder) > 255
            || ($initialFolder !== '' && preg_match('~(?:^|/)\.{1,2}(?:/|$)|^/|/$|//|[\\\\\x00-\x1f\x7f]~', $initialFolder))
        ) {
            return null;
        }
        foreach (['validation', 'imports', 'exports', 'links', 'listens', 'switcherConfig', 'additionalClasses'] as $key) {
            if (!empty($config[$key])) {
                return null;
            }
        }
        $extensions = preg_split('/\s+/', trim((string) ($config['allowedExtensions'] ?? '')), flags: PREG_SPLIT_NO_EMPTY);
        $maxSize = filter_var($config['maxFileSize'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!$extensions || array_filter($extensions, static fn (string $extension): bool => !ctype_alnum($extension)) || !$maxSize) {
            return null;
        }

        $store = (int) $category->getStoreId();
        $scoped = $store > 0 && $category->getId() && !$attribute->isScopeGlobal();
        $inherited = $scoped && !$this->overriddenValues->containsValue(CategoryInterface::class, $category, self::NAME, $store);
        $locked = $category->isLockedAttribute(self::NAME);
        $inheritDisabled = !empty($config['serviceDisabled']);
        $readOnly = $locked || ($inherited ? $inheritDisabled : !empty($config['disabled']));
        $preview = $this->preview($record[self::NAME][0] ?? [], $value);
        $defaultPreview = $inherited ? $preview : null;
        if ($scoped && !$inherited) {
            $default = $this->categories->get((int) $category->getId(), 0);
            $file = (string) $default->getData(self::NAME);
            if ($file !== '' && $this->files->isExist($file)) {
                $defaultPreview = $this->preview(
                    ['name' => $this->fileIo->getPathInfo($file)['basename'], 'url' => $this->images->getUrl($default)],
                    $file
                );
            }
        }
        return [
            'name' => self::NAME,
            'label' => (string) ($config['label'] ?? __('Category Image')),
            'scopeLabel' => (string) ($config['scopeLabel'] ?? ''),
            'value' => $value ?? '',
            // The image rows Magento's form posts for the stored image while it is unchanged (provider data).
            'posted' => $value !== null && $value !== '' && is_array($record[self::NAME] ?? null)
                ? array_values($record[self::NAME]) : [],
            'preview' => $preview,
            'defaultPreview' => $defaultPreview,
            'scoped' => $scoped,
            'inherited' => $inherited,
            'inheritDisabled' => $inheritDisabled || $readOnly,
            'readOnly' => $readOnly,
            'extensions' => $extensions,
            'maxSize' => $maxSize,
            'store' => $store,
            'initialFolder' => $initialFolder,
            'uploadUrl' => $upload['url'],
            'mediaUrl' => $this->stores->getStore($store)->getBaseUrl(MediaUrl::URL_TYPE_MEDIA),
        ];
    }

    private function preview(array $image, ?string $value): ?array
    {
        return $value && isset($image['name'], $image['url']) && is_string($image['name']) && is_string($image['url'])
            ? [
                'name' => $image['name'],
                'url' => $image['url'],
                'mediaPath' => ltrim($this->files->getRelativePathToMediaDirectory($value), '/'),
            ] : null;
    }
}
