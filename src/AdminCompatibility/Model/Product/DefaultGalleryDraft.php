<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Store\Model\Store;

class DefaultGalleryDraft
{
    public const TOKEN = 'hyva_admin_default_gallery_draft';
    public const DATA = 'hyva_admin_default_gallery_data';
    public const UNDO_ROLES = 'hyva_admin_default_gallery_undo_roles';
    public const IMAGE_KEYS = [
        'value_id', 'file', 'label', 'position', 'disabled', 'removed', 'media_type',
        'video_provider', 'video_url', 'video_title', 'video_description', 'video_metadata',
        'video_provider_default', 'video_url_default', 'video_title_default', 'video_description_default',
        'video_metadata_default', 'video_title_use_default', 'video_description_use_default',
    ];
    private const NO_SELECTION = 'no_selection';

    public function __construct(
        private readonly PreservedData $preservedData,
        private readonly ScopedSaveToken $tokens,
        private readonly GalleryRemoval $removals,
        private readonly Serialize $serializer
    ) {
    }

    public function prepare(Product $product): string
    {
        $revision = $this->revision($product);
        return $revision === null ? '' : $this->tokens->issue($product, $this->purpose($revision));
    }

    public function supportsRemovals(Product $product): bool
    {
        return $this->removals->supports($product->getData('media_gallery')['images'] ?? []);
    }

    public function read(Product $product, mixed $token, array $fields, mixed $undoRoles = null): ?array
    {
        $revision = $this->revision($product);
        if ($revision === null || !is_string($token) || !$this->tokens->matches($product, $this->purpose($revision), $token)) {
            return null;
        }

        $gallery = $fields['media_gallery'] ?? null;
        if (!is_array($gallery) || array_keys($gallery) !== ['images'] || !is_array($gallery['images'])
            || !array_is_list($gallery['images']) || count($gallery['images']) !== count($revision['images'])
        ) {
            return null;
        }

        $remaining = $revision['images'];
        $editable = array_fill_keys([...ScopedGallery::FIELDS, 'removed'], true);
        $choices = [self::NO_SELECTION];
        $removed = [];
        foreach ($gallery['images'] as $image) {
            $id = is_array($image) ? ($image['value_id'] ?? null) : null;
            $saved = is_string($id) ? ($remaining[$id] ?? null) : null;
            if ($saved === null || count($image) !== count($saved) || array_diff_key($image, $saved)
                || !$this->validControls($image)
            ) {
                return null;
            }
            foreach (array_diff_key($saved, $editable) as $key => $value) {
                if ($image[$key] !== $value) {
                    return null;
                }
            }
            if ($image['removed'] === '1') {
                $removed[$id] = true;
            } else {
                $choices[] = $saved['file'];
            }
            unset($remaining[$id]);
        }

        $roles = array_intersect_key($fields, $revision['roles']);
        if (count($roles) !== count($revision['roles']) || ($removed && !$this->supportsRemovals($product))) {
            return null;
        }
        foreach ($roles as $role) {
            if (!in_array($role, $choices, true)) {
                return null;
            }
        }

        $undoRoles = $this->undoRoles($undoRoles, $removed, $revision['roles']);
        return $undoRoles === null ? null : ['media_gallery' => $gallery, self::UNDO_ROLES => $undoRoles] + $roles;
    }

    public function restore(Product $product, array &$form, array &$draft): bool
    {
        $token = $draft[self::TOKEN] ?? null;
        $pending = $draft[self::DATA] ?? null;
        if ($token === null && $pending === null) {
            return true;
        }
        $index = array_search('gallery', array_column($form['groups'], 'id'), true);
        if ($index === false || !is_array($pending)
            || ($pending = $this->read($product, $token, $pending, $draft[self::UNDO_ROLES] ?? null)) === null
        ) {
            return false;
        }

        $group = &$form['groups'][$index];
        $data = &$group['data'];
        $posted = &$draft['product'];
        if (($group['template'] ?? null) !== 'Hyva_AdminCompatibility::product/widgets/gallery.phtml'
            || empty($data['defaultDraftToken']) || !$this->wasStripped($posted['media_gallery'] ?? null)
        ) {
            return false;
        }

        $images = array_column($pending['media_gallery']['images'], null, 'value_id');
        foreach ($data['images'] as &$image) {
            $id = $image['fields']['value_id'];
            if (($images[$id]['file'] ?? null) !== $image['fields']['file']) {
                return false;
            }
            $image['draft'] = array_intersect_key($images[$id], array_fill_keys([...ScopedGallery::FIELDS, 'removed'], true));
            $image['undoRoles'] = $pending[self::UNDO_ROLES][$id] ?? [];
            unset($images[$id]);
        }
        unset($image);
        if ($images || array_diff_key($data['roles'], $pending)) {
            return false;
        }
        foreach ($data['roles'] as $code => &$role) {
            $role['value'] = $pending[$code];
            unset($posted[$code]);
        }
        unset($role);
        unset($posted['media_gallery'], $draft[self::TOKEN], $draft[self::DATA], $draft[self::UNDO_ROLES]);

        return true;
    }

    public function wasStripped(mixed $gallery): bool
    {
        return $gallery === ['images' => []] || $gallery === ['images' => [], 'values' => []];
    }

    private function revision(Product $product): ?array
    {
        if (!$product->getId() || (int) $product->getStoreId() !== Store::DEFAULT_STORE_ID
            || !in_array($product->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true)
            || $product->isReadonly() || $product->getMediaReadonly() || $product->isLockedAttribute('media')
            || $product->isLockedAttribute('media_gallery')
        ) {
            return null;
        }

        $keys = array_fill_keys(self::IMAGE_KEYS, true);
        $images = [];
        foreach ($product->getData('media_gallery')['images'] ?? [] as $image) {
            $id = (int) ($image['value_id'] ?? 0);
            if ($id <= 0 || isset($images[$id]) || ($image['media_type'] ?? '') !== 'image'
                || !is_string($image['file'] ?? null) || $image['file'] === '' || !empty($image['removed'])
            ) {
                return null;
            }
            $image['removed'] = '0';
            $values = array_intersect_key($image, $keys);
            if (array_diff_key(array_fill_keys(ScopedGallery::FIELDS, true), $values)
                || array_filter($values, static fn (mixed $value): bool => $value !== null && !is_scalar($value))
            ) {
                return null;
            }
            ksort($values);
            $values = array_map(static fn (mixed $value): string => (string) $value, $values);
            if (!$this->validControls($values)) {
                return null;
            }
            $images[$id] = $values;
        }
        if (!$images) {
            return null;
        }
        ksort($images);

        $files = [self::NO_SELECTION, ...array_column($images, 'file')];
        $roles = [];
        foreach ($product->getMediaAttributes() as $code => $attribute) {
            if ($product->isLockedAttribute($code) || $attribute->getBackendType() !== 'varchar'
                || $attribute->getIsRequired() || $this->preservedData->usesDefinitionDefault($attribute)
            ) {
                return null;
            }
            $roles[$code] = (string) ($product->getData($code) ?: self::NO_SELECTION);
            if (!in_array($roles[$code], $files, true)) {
                return null;
            }
        }
        ksort($roles);
        return ['images' => $images, 'roles' => $roles];
    }

    private function validControls(array $image): bool
    {
        return in_array($image['removed'], ['0', '1'], true) && in_array($image['disabled'], ['0', '1'], true)
            && is_string($image['position']) && preg_match('/\A[0-9]{0,6}\z/', $image['position'])
            && is_string($image['label']) && mb_check_encoding($image['label'], 'UTF-8')
            && !str_contains($image['label'], "\0") && mb_strlen($image['label'], 'UTF-8') <= 255;
    }

    private function undoRoles(mixed $encoded, array $removed, array $roles): ?array
    {
        if ($encoded === null) {
            return [];
        }
        $undo = is_string($encoded) && strlen($encoded) <= 16384 ? json_decode($encoded, true, 4) : null;
        if (!is_array($undo) || array_diff_key($undo, $removed)) {
            return null;
        }
        foreach ($undo as $codes) {
            if (!is_array($codes) || !array_is_list($codes) || count($codes) > count($roles)
                || array_filter($codes, static fn (mixed $code): bool => !is_string($code) || !array_key_exists($code, $roles))
            ) {
                return null;
            }
        }
        return $undo;
    }

    private function purpose(array $revision): string
    {
        return self::TOKEN . ':' . hash('sha256', $this->serializer->serialize($revision));
    }
}
