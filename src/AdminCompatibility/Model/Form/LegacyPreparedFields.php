<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

/**
 * Reads and changes the translated fields of a discovered PHP form (the `groups` and `hidden` of the prepared form),
 * addressed by the HTML ID of Magento's element, for companions and tab adapters.
 */
class LegacyPreparedFields
{
    /**
     * The native field ID of a Magento element.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless field ID helper for legacy form adapters.
    public static function id(string $htmlId): string
    {
        return 'legacy-form-' . preg_replace('/[^a-zA-Z0-9_-]/', '-', $htmlId);
    }

    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless field lookup for legacy form adapters.
    public static function find(array $prepared, string $htmlId): ?array
    {
        $id = self::id($htmlId);
        foreach (self::all($prepared) as $field) {
            if (($field['id'] ?? null) === $id) {
                return $field;
            }
        }
        return null;
    }

    /**
     * @param callable(array): array $change
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Transforms the given fields without adapter state.
    public static function update(array $prepared, string $htmlId, callable $change): array
    {
        $id = self::id($htmlId);
        foreach ($prepared['groups'] ?? [] as $group => $section) {
            foreach ($section['fields'] as $index => $field) {
                if (($field['id'] ?? null) === $id) {
                    $prepared['groups'][$group]['fields'][$index] = $change($field);
                }
            }
        }
        foreach ($prepared['hidden'] ?? [] as $index => $field) {
            if (($field['id'] ?? null) === $id) {
                $prepared['hidden'][$index] = $change($field);
            }
        }
        return $prepared;
    }

    /**
     * Adds a rule of the native field dependencies (legacy-form.js): `fields` rules show, hide, turn on or turn off
     * fields per value of a source field, `options` rules keep only some options of a list.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Adds a dependency without adapter state.
    public static function depend(array $prepared, string $kind, array $rule): array
    {
        $prepared['dependencies'][$kind][] = $rule;
        return $prepared;
    }

    /** @return array<int, array> */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Stateless field list helper for legacy form adapters.
    public static function all(array $prepared): array
    {
        return array_merge($prepared['hidden'] ?? [], ...array_column($prepared['groups'] ?? [], 'fields'));
    }
}
