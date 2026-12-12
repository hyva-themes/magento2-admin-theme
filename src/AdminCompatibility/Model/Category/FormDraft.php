<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Api\Data\CategoryInterface;
use Magento\Catalog\Model\Category;

class FormDraft
{
    public function __construct(
        private readonly ImageDraft $images,
        private readonly array $styleFields = []
    ) {
    }

    public function matches(Category $category, ?CategoryInterface $parent, array $draft): bool
    {
        $identity = ['store_id' => (int) $category->getStoreId()] + ($parent
            ? ['parent' => (int) $parent->getId()] : ['entity_id' => (int) $category->getId()]);
        // An existing category posts parent 0, as Magento's form does; a new one posts no entity id.
        if (!is_string($draft['form_key'] ?? null)
            || ($parent ? array_key_exists('entity_id', $draft) : !in_array($draft['parent'] ?? '0', ['', '0'], true))
        ) {
            return false;
        }
        foreach ($identity as $key => $id) {
            $value = $draft[$key] ?? null;
            if ((!is_int($value) && !is_string($value)) || !ctype_digit((string) $value) || (int) $value !== $id) {
                return false;
            }
        }

        return true;
    }

    public function restore(
        Category $category,
        array $draft,
        array $groups,
        array $image,
        array $hidden,
        array $providerValues = []
    ): ?array {
        $payload = $this->styleFields['payload'] ?? null;
        $clear = $this->styleFields['clear'] ?? null;
        $toggle = $this->styleFields['toggle'] ?? null;
        $css = $payload !== null ? ($draft[$payload] ?? []) : [];
        $cleared = $clear !== null && array_key_exists($clear, $draft);
        if (!is_array($css) || array_filter($css, static fn ($value): bool => !is_string($value))
            || ($cleared && $this->flag($draft[$clear]) !== true)
        ) {
            return null;
        }
        if ($image && is_array($draft[$image['name']] ?? null)) {
            $image = $this->images->restore($image, $draft[$image['name']]);
            if ($image === null) {
                return null;
            }
            unset($draft[$image['name']]);
        }
        $values = $this->flatten(array_diff_key($draft, array_flip([
            'form_key', 'store_id', 'entity_id', 'parent', ...array_filter([$payload, $clear]),
        ])));
        if ($values === null) {
            return null;
        }
        $groups = $this->restoreFields($category, $groups, $values);
        if ($groups === null || ($image && !$this->restoreImage($image, $values))) {
            return null;
        }
        foreach ($values as $name => $value) {
            // A module's form data the editor posts unchanged.
            if (array_key_exists($name, $providerValues) || array_key_exists($name . '[0]', $providerValues)) {
                $items = is_array($value) ? $value : ['' => $value];
                foreach ($items as $index => $item) {
                    $key = $index === '' ? $name : $name . '[' . $index . ']';
                    if (!is_scalar($item) || (string) $item !== ($providerValues[$key] ?? null)) {
                        return null;
                    }
                }
                continue;
            }
            $expected = str_starts_with($name, 'use_default[') ? ($hidden[$name] ?? null) : $category->getOrigData($name);
            if (!array_key_exists($name, $hidden) || !is_scalar($value) || (string) $value !== (string) $expected) {
                return null;
            }
        }

        return [
            'groups' => $groups,
            'imageField' => $image,
            'contentDraft' => (bool) $css || $this->changed($category, $draft, 'description')
                || ($toggle !== null && $this->changed($category, $draft, $toggle)),
            'stylesCleared' => $cleared,
        ];
    }

    private function restoreFields(Category $category, array $groups, array &$values): ?array
    {
        foreach ($groups as &$group) {
            foreach ($group['fields'] as &$field) {
                $name = $field['name'];
                $present = array_key_exists($name, $values);
                if ($present) {
                    $value = $values[$name];
                    if ($field['disabled'] || ($field['type'] === 'checkbox'
                            && !in_array((string) $field['value'], array_map('strval', $field['valueMap']), true))
                        || (!is_scalar($value) && ($field['type'] !== 'multiselect'
                        || !is_array($value) || array_filter($value, static fn ($item): bool => !is_scalar($item))))) {
                        return null;
                    }
                    unset($values[$name]);
                }

                if (isset($field['inherit'])) {
                    $inherit = $field['inherit'];
                    $checked = $this->inheritance($values, $inherit['name'], $present, $inherit['checked']);
                    if ($checked === null) {
                        return null;
                    }
                    if ($checked && !$inherit['checked'] && str_starts_with($inherit['name'], 'use_default[')
                        && !str_contains($name, '[') && in_array($field['type'], ['input', 'textarea', 'wysiwyg'], true)
                    ) {
                        $resource = $category->getResource();
                        if (!$resource->getAttribute($name)) {
                            return null;
                        }
                        $default = $resource->getAttributeRawValue((int) $category->getId(), $name, 0);
                        if ($default !== [] && $default !== null && !is_scalar($default)) {
                            return null;
                        }
                        $field['value'] = is_scalar($default) ? (string) $default : '';
                    }
                    $field['inherit']['checked'] = $checked;
                }
            }
            unset($field);
        }
        unset($group);

        return $groups;
    }

    private function restoreImage(array &$image, array &$values): bool
    {
        $name = $image['name'];
        $pending = isset($image['draftFields']);
        $present = $pending || array_key_exists($name, $values);
        if ($present && !$pending) {
            $value = $values[$name];
            if (!is_string($value) || ($value !== $image['value'] && ($value !== '' || $image['readOnly']))) {
                return false;
            }
            if ($value === '') {
                $image['value'] = '';
                $image['preview'] = null;
            }
            unset($values[$name]);
        }
        if ($image['scoped']) {
            $checked = $this->inheritance($values, 'use_default[' . $name . ']', $present, $image['inherited']);
            if ($checked === null || ($checked && $pending) || ($image['inheritDisabled'] && $checked !== $image['inherited'])) {
                return false;
            }
            $image['inherited'] = $checked;
        }

        return true;
    }

    private function inheritance(array &$values, string $name, bool $present, bool $checked): ?bool
    {
        if (array_key_exists($name, $values)) {
            $checked = $this->flag($values[$name]);
            unset($values[$name]);
            return $checked;
        }

        return !$present && $checked;
    }

    private function flag(mixed $value): ?bool
    {
        return match ($value) {
            '1', 1, true, 'true' => true,
            '0', 0, false, 'false' => false,
            default => null,
        };
    }

    private function changed(Category $category, array $draft, string $name): bool
    {
        return array_key_exists($name, $draft) && is_scalar($draft[$name])
            && (string) $draft[$name] !== (string) $category->getOrigData($name);
    }

    private function flatten(array $values, string $prefix = ''): ?array
    {
        $flat = [];
        foreach ($values as $key => $value) {
            if (!preg_match('/\A[a-zA-Z0-9_]+\z/', (string) $key)) {
                return null;
            }
            $name = $prefix === '' ? $key : $prefix . '[' . $key . ']';
            if (is_array($value) && !array_is_list($value)) {
                $nested = $this->flatten($value, $name);
                if ($nested === null) {
                    return null;
                }
                $flat += $nested;
            } else {
                $flat[$name] = $value;
            }
        }

        return $flat;
    }
}
