<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Attribute\ScopeOverriddenValue;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Store\Model\StoreManagerInterface;

class ScopedGallery
{
    public const MARKER = 'hyva_admin_scoped_gallery';
    public const DRAFT_TOKEN = 'hyva_admin_scoped_gallery_draft';
    public const DRAFT_IMAGES = 'hyva_admin_scoped_gallery_images';
    public const FIELDS = ['label', 'position', 'disabled'];
    public const KEYS = [
        'value_id', 'file', 'media_type', 'label', 'position', 'disabled',
        'label_use_default', 'position_use_default', 'disabled_use_default',
    ];
    public const VIDEO_FIELDS = ['video_title', 'video_description'];
    public const VIDEO_KEYS = [
        'video_title', 'video_description', 'video_title_use_default', 'video_description_use_default',
    ];
    private const NO_SELECTION = 'no_selection';

    public function __construct(
        private readonly PreservedData $preservedData,
        private readonly ScopedSaveToken $tokens,
        private readonly StoreManagerInterface $stores,
        private readonly GalleryDefaults $defaults,
        private readonly ScopeOverriddenValue $overridden,
        private readonly Serialize $serializer,
        private readonly File $file
    ) {
    }

    public function prepare(Product $product): ?string
    {
        return $this->files($product) === null ? null : $this->tokens->issue($product, self::MARKER);
    }

    public function accepts(Product $product, mixed $token, mixed $gallery): bool
    {
        $files = $this->files($product);
        if (!$files || !is_string($token) || !$this->tokens->matches($product, self::MARKER, $token)
            || !is_array($gallery) || array_keys($gallery) !== ['images'] || !is_array($gallery['images'])
            || !$gallery['images'] || !array_is_list($gallery['images']) || count($gallery['images']) > count($files)
        ) {
            return false;
        }
        foreach ($gallery['images'] as $image) {
            if (!is_array($image) || !is_string($image['value_id'] ?? null) || !isset($files[$image['value_id']])) {
                return false;
            }
            $saved = $files[$image['value_id']];
            $hasVideoText = count($image) > count(self::KEYS);
            $keys = array_fill_keys($hasVideoText ? [...self::KEYS, ...self::VIDEO_KEYS] : self::KEYS, true);
            if (count($image) !== count($keys) || array_diff_key($image, $keys)
                || $image['file'] !== $saved['file'] || $image['media_type'] !== $saved['media_type']
                || !$this->isText($image['label']) || mb_strlen($image['label'], 'UTF-8') > 255
                || !is_string($image['position']) || !preg_match('/\A[0-9]{0,6}\z/', $image['position'])
                || !in_array($image['disabled'], ['0', '1'], true)
                || ($hasVideoText && (!self::supportsVideoText($saved) || !$this->validVideoText($image)))
            ) {
                return false;
            }
            foreach (self::FIELDS as $field) {
                if (!in_array($image[$field . '_use_default'], ['0', '1'], true)) {
                    return false;
                }
            }
            unset($files[$image['value_id']]);
        }
        return true;
    }

    public function roleFields(Product $product, array $images): array
    {
        $options = [self::NO_SELECTION => (string) __('No selection')];
        foreach ($images as $image) {
            $path = $image['fields']['file'];
            $options[$path] = (string) (($image['fields']['label'] ?? '') ?: $this->file->getPathInfo($path)['basename']);
        }
        $choices = [];
        foreach ($options as $value => $label) {
            $choices[] = ['value' => $value, 'label' => $label];
        }
        $defaults = $this->overridden->getDefaultValues(ProductInterface::class, $product);
        $fields = [];
        foreach ($this->roleAttributes($product) as $code => $attribute) {
            $current = (string) ($product->getData($code) ?: self::NO_SELECTION);
            $default = (string) (($defaults[$code] ?? '') ?: self::NO_SELECTION);
            if (!isset($options[$current], $options[$default])) {
                continue;
            }
            $fields[] = [
                'id' => 'product_' . $code,
                'scope' => $code,
                'scopeLabel' => '[STORE VIEW]',
                'name' => 'product[' . $code . ']',
                'label' => (string) $attribute->getFrontend()->getLabel(),
                'notice' => '',
                'type' => 'select',
                'value' => $current,
                'omitUntouched' => false,
                'options' => $choices,
                'disabled' => false,
                'required' => false,
                'validation' => [],
                'inherit' => [
                    'name' => 'use_default[' . $code . ']',
                    'value' => '1',
                    'checked' => !$this->hasOverride($product, $code),
                    'label' => __('Use Default Value'),
                    'defaultValue' => $default,
                ],
            ];
        }

        return $fields;
    }

    public function acceptsRoles(Product $product, mixed $token, array $fields, array $inheritance): bool
    {
        $roles = array_intersect_key($fields, $this->roleAttributes($product));
        if (!$roles) {
            return true;
        }
        $files = $this->files($product);
        if (!$files || !is_string($token) || !$this->tokens->matches($product, self::MARKER, $token)) {
            return false;
        }
        $choices = array_fill_keys([self::NO_SELECTION, ...array_column($files, 'file')], true);
        foreach ($roles as $code => $value) {
            $flag = $inheritance[$code] ?? null;
            if (!is_string($value) || !in_array($flag, ['0', '1'], true)
                || ($flag === '0' && !isset($choices[$value]))
            ) {
                return false;
            }
        }

        return true;
    }

    public function withRoleImages(Product $product, array $fields, array $inheritance): ?array
    {
        $paths = [];
        $defaults = null;
        foreach (array_intersect_key($fields, $this->roleAttributes($product)) as $code => $value) {
            $overridden = $this->hasOverride($product, $code);
            $current = $product->getOrigData($code);
            if ($inheritance[$code] === '1') {
                if (!$overridden) {
                    continue;
                }
                $defaults ??= $this->overridden->getDefaultValues(ProductInterface::class, $product);
                $value = $defaults[$code] ?? self::NO_SELECTION;
            } elseif ($overridden && $value === $current) {
                continue;
            }
            $paths[] = $value === self::NO_SELECTION ? $current : $value;
        }
        if (!$paths) {
            return null;
        }

        $saved = $this->defaults->process($product, $product->getOrigData('media_gallery'));
        $gallery = $product->getData('media_gallery');
        $images = isset($fields['media_gallery']) ? $gallery['images'] : [];
        // Keep Magento’s role label handling without writing inherited gallery values as local overrides.
        $present = array_fill_keys(array_column($images, 'file'), true);
        foreach ($saved['images'] ?? [] as $image) {
            if (!isset($present[$image['file']]) && in_array($image['file'], $paths, true)) {
                $keys = [...self::KEYS, 'video_url_default', 'video_title_default'];
                $images[] = array_intersect_key($image, array_fill_keys($keys, true));
            }
        }
        $gallery['images'] = $images;
        return $gallery;
    }

    public function preserveOmittedRoles(Product $product, string $marker, array $fields): void
    {
        if (!$this->tokens->matches($product, self::MARKER, $marker)) {
            return;
        }
        foreach (array_keys(array_diff_key($this->roleAttributes($product), $fields)) as $code) {
            // Omit these keys from EAV saves and Magento’s media change detection.
            $product->unsetData($code);
            $product->setOrigData($code, null);
        }
    }

    private function roleAttributes(Product $product): array
    {
        // Not static: the check reads $this->preservedData.
        return array_filter($product->getMediaAttributes(), fn (AbstractAttribute $attribute): bool =>
            $attribute->isScopeStore() && $attribute->getBackendType() === 'varchar'
            && !$product->isLockedAttribute($attribute->getAttributeCode())
            && !$attribute->getIsRequired() && !$this->preservedData->usesDefinitionDefault($attribute));
    }

    private function hasOverride(Product $product, string $code): bool
    {
        return $this->overridden->containsValue(ProductInterface::class, $product, $code, (int) $product->getStoreId());
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- The gallery renderer and save plugin share this data-only capability check.
    public static function supportsVideoText(array $image): bool
    {
        return ($image['media_type'] ?? null) === 'external-video'
            && is_string($image['video_url_default'] ?? null) && !empty($image['video_url_default'])
            && is_string($image['video_title_default'] ?? null) && !empty($image['video_title_default'])
            && array_key_exists('video_description_default', $image);
    }

    private function validVideoText(array $image): bool
    {
        return in_array($image['video_title_use_default'], ['0', '1'], true)
            && in_array($image['video_description_use_default'], ['0', '1'], true)
            && $this->isText($image['video_title']) && mb_strlen($image['video_title'], 'UTF-8') <= 255
            && ($image['video_title_use_default'] === '1' || trim($image['video_title']) !== '')
            && $this->isText($image['video_description']) && strlen($image['video_description']) <= 65535;
    }

    private function isText(mixed $value): bool
    {
        return is_string($value) && mb_check_encoding($value, 'UTF-8') && !str_contains($value, "\0");
    }

    public function draftToken(Product $product, array $gallery): string
    {
        return $this->tokens->issue($product, $this->draftPurpose($gallery));
    }

    public function matchesDraft(Product $product, mixed $token): bool
    {
        return is_string($token) && $this->tokens->matches(
            $product,
            $this->draftPurpose($this->defaults->process($product) ?? []),
            $token
        );
    }

    public function restore(Product $product, array $group, mixed $marker, mixed $token, mixed $gallery): ?array
    {
        if (empty($group['data']['draftToken']) || !is_string($token)
            || !$this->tokens->sameSignature($token, $group['data']['draftToken'])
            || !$this->accepts($product, $marker, $gallery)
        ) {
            return null;
        }

        $images = array_column($gallery['images'], null, 'value_id');
        foreach ($group['data']['images'] as &$image) {
            $id = $image['fields']['value_id'];
            if (isset($images[$id])) {
                $image['draft'] = $images[$id];
                unset($images[$id]);
            }
        }
        unset($image);
        return $images ? null : $group;
    }

    private function draftPurpose(array $gallery): string
    {
        $revision = [];
        $fields = [...self::KEYS, 'label_default', 'position_default', 'disabled_default'];
        foreach ($gallery['images'] ?? [] as $image) {
            $keys = self::supportsVideoText($image)
                ? [...$fields, ...self::VIDEO_KEYS, 'video_url_default', 'video_title_default', 'video_description_default']
                : $fields;
            foreach ($keys as $field) {
                $revision[$image['value_id']][$field] = (string) ($image[$field] ?? '');
            }
        }
        ksort($revision);
        return self::DRAFT_TOKEN . ':' . hash('sha256', $this->serializer->serialize($revision));
    }

    private function files(Product $product): ?array
    {
        $store = (int) $product->getStoreId();
        if (!$this->defaults->supportsScopedEditing()
            || !$product->getId() || !$store || $this->stores->hasSingleStore() || $product->isReadonly()
            || $product->getMediaReadonly() || $product->isLockedAttribute('media')
            || $product->isLockedAttribute('media_gallery') || !in_array($store, $product->getStoreIds(), false)
        ) {
            return null;
        }
        $files = [];
        foreach ($product->getData('media_gallery')['images'] ?? [] as $image) {
            $id = (int) ($image['value_id'] ?? 0);
            $type = $image['media_type'] ?? '';
            if ($id <= 0 || isset($files[$id]) || !in_array($type, ['image', 'external-video'], true)
                || empty($image['file']) || !is_string($image['file']) || !empty($image['removed'])
            ) {
                return null;
            }
            $files[$id] = $image;
        }
        return $files ?: null;
    }
}
