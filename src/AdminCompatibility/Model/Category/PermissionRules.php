<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

/**
 * The rows of Adobe Commerce's Category Permissions grid, read from the dynamic rows Magento_CatalogPermissions adds to
 * the category form, and the rows a rejected save brings back.
 *
 * Magento's grid posts `permissions[n][…]` only for rows that are new, changed or deleted: each with its fields, its
 * `record_id`, `_changed` once a field differs from its first value and `_deleted` = 1 once removed. The section's
 * script does the same; this class prepares what it starts from.
 */
class PermissionRules
{
    public const WEBSITE = 'website_id';
    public const GROUP = 'customer_group_id';
    public const ID = 'id';
    public const DELETE_PROPERTY = '_deleted';
    public const DELETE_VALUE = '1';
    public const CHANGED_PROPERTY = '_changed';
    /** Magento's value for "All Websites" and "All Customer Groups" (stored as NULL). */
    public const ALL = '-1';
    private const ROW_FIELDS = [self::WEBSITE, self::GROUP, 'is_delete', self::ID];
    private const GRANT_VALUES = ['-1', '-2', '0'];
    private const POSTED_KEYS = [self::ID, self::WEBSITE, self::GROUP, 'record_id', self::CHANGED_PROPERTY,
        self::DELETE_PROPERTY];

    /**
     * The grid's columns from the configuration of its record's children, or null when it is not the stock grid.
     *
     * @param array<string, array> $children UI component configuration of the record's children, by name
     * @return array{website: array, group: array, grants: array<int, array>}|null
     */
    public function columns(array $children): ?array
    {
        $grants = array_diff_key($children, array_flip(self::ROW_FIELDS));
        if (array_diff(self::ROW_FIELDS, array_keys($children)) || count($grants) !== 3
            || ($children[self::ID]['formElement'] ?? '') !== 'input'
            || ($children[self::ID]['dataScope'] ?? '') !== self::ID
        ) {
            return null;
        }
        $website = $this->website($children[self::WEBSITE]);
        $group = $this->group($children[self::GROUP]);
        if ($website === null || $group === null) {
            return null;
        }

        $columns = [];
        uasort($grants, static fn (array $a, array $b): int => (int) ($a['sortOrder'] ?? 0) <=> (int) ($b['sortOrder'] ?? 0));
        foreach ($grants as $code => $config) {
            $grant = $this->grant((string) $code, $config, array_keys($grants));
            if ($grant === null) {
                return null;
            }
            $columns[$code] = $grant;
        }
        // A grant is off while one it follows is Deny: the one that imports its state, or the one that exports to it.
        foreach ($grants as $code => $config) {
            $target = $config['exports']['value'] ?? null;
            if ($target === null) {
                continue;
            }
            $follower = $this->sibling((string) $target, 'toggleDisabled', array_keys($grants));
            if ($follower === null) {
                return null;
            }
            $columns[$follower]['follows'][] = $code;
        }
        foreach ($columns as &$column) {
            $column['follows'] = array_values(array_unique($column['follows']));
        }
        unset($column);

        return ['website' => $website, 'group' => $group, 'grants' => array_values($columns)];
    }

    /**
     * The saved rows as Magento's permissions block gives them to its grid: the ID, "All" (-1) for an empty website or
     * customer group, and the grants, all as strings.
     *
     * @param iterable<array<string, mixed>> $permissions rows of magento_catalogpermissions
     * @param string[] $grantCodes
     * @return array<int, array<string, string>>
     */
    public function rows(iterable $permissions, array $grantCodes): array
    {
        $rows = [];
        foreach ($permissions as $permission) {
            $row = [
                self::ID => (string) ($permission['permission_id'] ?? ''),
                self::WEBSITE => (string) ($permission[self::WEBSITE] ?? self::ALL),
                self::GROUP => (string) ($permission[self::GROUP] ?? self::ALL),
            ];
            foreach ($grantCodes as $code) {
                $row[$code] = (string) ($permission[$code] ?? '0');
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /**
     * The rows of a rejected save: the saved rows with the posted changes and removals, then the posted new rows.
     *
     * @param array<int, array<string, string>> $rows saved rows ({@see rows()})
     * @param mixed $posted the posted `permissions` value
     * @param string[] $grantCodes
     * @return array<int, array{values: array<string, string>, changed: bool, deleted: bool}>|null null when the
     *     posted rows are not ones the grid could have sent
     */
    public function restore(array $rows, mixed $posted, array $grantCodes): ?array
    {
        if (!is_array($posted)) {
            return null;
        }
        $allowed = array_flip([...self::POSTED_KEYS, ...$grantCodes]);
        $restored = [];
        foreach ($rows as $row) {
            $restored[$row[self::ID]] = ['values' => $row, 'changed' => false, 'deleted' => false];
        }
        $new = [];
        foreach ($posted as $entry) {
            if (!is_array($entry) || array_diff_key($entry, $allowed)
                || array_filter($entry, static fn (mixed $value): bool => !is_scalar($value))
            ) {
                return null;
            }
            $entry = array_map('strval', $entry);
            $deleted = ($entry[self::DELETE_PROPERTY] ?? '') === self::DELETE_VALUE;
            $id = $entry[self::ID] ?? '';
            foreach ($grantCodes as $code) {
                if (isset($entry[$code]) && !in_array($entry[$code], self::GRANT_VALUES, true)) {
                    return null;
                }
            }
            $values = array_intersect_key($entry, array_flip([self::WEBSITE, self::GROUP, ...$grantCodes]));
            if ($id !== '') {
                if (!isset($restored[$id])) {
                    return null;
                }
                $restored[$id] = [
                    'values' => $values + $restored[$id]['values'],
                    'changed' => ($entry[self::CHANGED_PROPERTY] ?? '') === 'true',
                    'deleted' => $deleted,
                ];
                continue;
            }
            if (!$deleted) {
                $new[] = [
                    'values' => $values + [self::ID => '', self::WEBSITE => '', self::GROUP => '']
                        + array_fill_keys($grantCodes, '0'),
                    'changed' => true,
                    'deleted' => false,
                ];
            }
        }

        return [...array_values($restored), ...$new];
    }

    /**
     * The website column: a select of the websites, or one hidden value where the store has a single website.
     *
     * @param array $config
     * @return array<string, mixed>|null
     */
    private function website(array $config): ?array
    {
        if (($config['dataScope'] ?? '') !== self::WEBSITE) {
            return null;
        }
        if (($config['formElement'] ?? '') === 'hidden') {
            return ['hidden' => true, 'default' => (string) ($config['default'] ?? ''), 'options' => [],
                'label' => (string) ($config['label'] ?? __('Website'))];
        }
        $options = $this->options($config);
        if (($config['formElement'] ?? '') !== 'select' || $options === null) {
            return null;
        }

        return ['hidden' => false, 'default' => '', 'options' => $options,
            'label' => (string) ($config['label'] ?? __('Website'))];
    }

    /**
     * The customer group column: Magento's searchable single select with "All Customer Groups" first.
     *
     * @param array $config
     * @return array<string, mixed>|null
     */
    private function group(array $config): ?array
    {
        $options = $this->options($config);
        if (($config['dataScope'] ?? '') !== self::GROUP || ($config['formElement'] ?? '') !== 'select'
            || !empty($config['multiple']) || $options === null
        ) {
            return null;
        }
        if (!in_array('', array_column($options, 'value'), true)) {
            $placeholder = (string) ($config['selectedPlaceholders']['defaultPlaceholder'] ?? __('-- Please select --'));
            array_unshift($options, ['value' => '', 'label' => $placeholder]);
        }

        return ['options' => $options, 'label' => (string) ($config['label'] ?? __('Customer Group'))];
    }

    /**
     * One grant: Allow, Deny and Use parent, with the label Magento shows after the parent's value.
     *
     * @param string $code
     * @param array $config
     * @param string[] $codes all grant codes
     * @return array<string, mixed>|null
     */
    private function grant(string $code, array $config, array $codes): ?array
    {
        $options = [];
        foreach ((array) ($config['options'] ?? []) as $option) {
            if (!is_array($option) || !is_scalar($option['value'] ?? null) || !$this->isText($option['label'] ?? null)) {
                return null;
            }
            $options[] = [
                'value' => (string) $option['value'],
                'label' => (string) $option['label'],
                'parent' => (string) ($option['secondaryLabel'] ?? ''),
            ];
        }
        $values = array_column($options, 'value');
        sort($values);
        $expected = self::GRANT_VALUES;
        sort($expected);
        $follows = [];
        $source = $config['imports']['toggleDisabled'] ?? null;
        if ($source !== null) {
            $follows[] = $this->sibling((string) $source, 'value', $codes);
        }
        if (($config['dataScope'] ?? '') !== $code || ($config['formElement'] ?? '') !== 'radioset'
            || $values !== $expected || !is_string($config['grantCode'] ?? null) || in_array(null, $follows, true)
            || array_diff(array_keys((array) ($config['imports'] ?? [])), ['toggleDisabled', '__disableTmpl'])
            || array_diff(array_keys((array) ($config['exports'] ?? [])), ['value', '__disableTmpl'])
        ) {
            return null;
        }

        return [
            'code' => $code,
            'key' => $config['grantCode'],
            'label' => (string) ($config['label'] ?? $code),
            'default' => (string) ($config['value'] ?? '0'),
            'options' => $options,
            'follows' => $follows,
        ];
    }

    /**
     * The sibling grant a link such as `${ $.parentName }.grant_x:value` names, or null.
     *
     * @param string $link
     * @param string $property
     * @param string[] $codes
     * @return string|null
     */
    private function sibling(string $link, string $property, array $codes): ?string
    {
        if (!preg_match('/\A\$\{ \$\.parentName \}\.([a-z_]+):' . $property . '\z/', $link, $match)
            || !in_array($match[1], $codes, true)
        ) {
            return null;
        }

        return $match[1];
    }

    /**
     * Whether a label is text: a string or a translated phrase.
     *
     * @param mixed $label
     * @return bool
     */
    private function isText(mixed $label): bool
    {
        return is_scalar($label) || $label instanceof \Stringable;
    }

    /**
     * Flat option list with string values, or null when an option is malformed or grouped.
     *
     * @param array $config
     * @return array<int, array{value: string, label: string}>|null
     */
    private function options(array $config): ?array
    {
        $options = [];
        foreach ((array) ($config['options'] ?? []) as $option) {
            if (!is_array($option) || !is_scalar($option['value'] ?? null) || !$this->isText($option['label'] ?? null)) {
                return null;
            }
            $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
        }

        return $options ?: null;
    }
}
