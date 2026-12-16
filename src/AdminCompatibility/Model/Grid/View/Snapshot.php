<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Hyva\AdminCompatibility\Model\Grid\ListingInput;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;

/**
 * A grid view's state: filters, search, sorting, page size and the visible columns in order. A snapshot keeps only
 * what differs from the listing's defaults ("All"), so a saved view stays small and follows later default changes.
 *
 * Shape: {filters?: {key: string|string[]|{from?, to?}}, search?: string, sorting?: {field, direction}, pageSize?: int,
 * columns?: string[]}. Every snapshot is checked again against the listing before it is applied (restrict()).
 */
class Snapshot
{
    public const MAX_FILTERS = 20;
    public const MAX_COLUMNS = 100;
    private const KEYS = ['filters', 'search', 'sorting', 'pageSize', 'columns'];
    private const KEY = '/\A[a-zA-Z0-9_]{1,64}\z/';
    private const RANGES = ['textRange', 'dateRange'];

    /**
     * The snapshot in its strict shape, or null when anything in it is not.
     */
    public function normalise(mixed $raw): ?array
    {
        if (!is_array($raw) || array_diff_key($raw, array_flip(self::KEYS))) {
            return null;
        }
        $snapshot = [];
        if (isset($raw['filters'])) {
            $filters = $this->filters($raw['filters']);
            if ($filters === null) {
                return null;
            }
            if ($filters) {
                $snapshot['filters'] = $filters;
            }
        }
        if (isset($raw['search'])) {
            if (!is_string($raw['search']) || mb_strlen($raw['search']) > 200) {
                return null;
            }
            if (trim($raw['search']) !== '') {
                $snapshot['search'] = trim($raw['search']);
            }
        }
        if (isset($raw['sorting'])) {
            $sorting = $raw['sorting'];
            if (!is_array($sorting) || array_keys($sorting) !== ['field', 'direction']
                || !is_string($sorting['field']) || !preg_match(self::KEY, $sorting['field'])
                || !in_array($sorting['direction'], ['asc', 'desc'], true)
            ) {
                return null;
            }
            $snapshot['sorting'] = $sorting;
        }
        if (isset($raw['pageSize'])) {
            if (!is_int($raw['pageSize']) || $raw['pageSize'] < 1 || $raw['pageSize'] > 999) {
                return null;
            }
            $snapshot['pageSize'] = $raw['pageSize'];
        }
        if (isset($raw['columns'])) {
            $columns = $raw['columns'];
            if (!is_array($columns) || !array_is_list($columns) || count($columns) > self::MAX_COLUMNS) {
                return null;
            }
            foreach ($columns as $column) {
                if (!is_string($column) || !preg_match(self::KEY, $column)) {
                    return null;
                }
            }
            $snapshot['columns'] = array_values(array_unique($columns));
        }

        return $snapshot;
    }

    /**
     * What a grid state (ListingInput's query and the chosen columns, or null when no column choice was made) changes
     * from the listing's defaults: ['sorting' => array, 'pageSize' => int, 'columns' => string[]].
     */
    public function fromState(array $query, ?array $columns, array $defaults): array
    {
        $snapshot = [];
        $filters = $this->filters($query['filters'] ?? []);
        if ($filters) {
            $snapshot['filters'] = $filters;
        }
        $search = trim((string) ($query['search'] ?? ''));
        if ($search !== '') {
            $snapshot['search'] = mb_substr($search, 0, 200);
        }
        $sorting = $query['sorting'] ?? [];
        if (isset($sorting['field'], $sorting['direction']) && $sorting !== ($defaults['sorting'] ?? [])) {
            $snapshot['sorting'] = ['field' => (string) $sorting['field'], 'direction' => (string) $sorting['direction']];
        }
        $size = (int) ($query['paging']['pageSize'] ?? 0);
        if ($size > 0 && $size !== (int) ($defaults['pageSize'] ?? 0)) {
            $snapshot['pageSize'] = $size;
        }
        if ($columns !== null && array_values($columns) !== array_values($defaults['columns'] ?? [])) {
            $snapshot['columns'] = array_values($columns);
        }

        return $this->normalise($snapshot) ?? [];
    }

    /**
     * Converts the data of a Magento bookmark view (ui_bookmark) into a snapshot.
     */
    public function fromBookmark(array $data, UiBookmarks $bookmarks, array $filterAdapters, array $defaults): ?array
    {
        $query = $bookmarks->query($data, false, $filterAdapters, $defaults['multiple'] ?? []);
        if ($query === null) {
            return null;
        }
        $columns = null;
        if (is_array($data['columns'] ?? null)) {
            $positions = array_filter((array) ($data['positions'] ?? []), 'is_int');
            asort($positions, SORT_NUMERIC);
            $ordered = array_replace(array_intersect_key($positions, $data['columns']), $data['columns']);
            $columns = [];
            foreach ($ordered as $key => $column) {
                if (is_string($key) && ($data['columns'][$key]['visible'] ?? false) === true && preg_match(self::KEY, $key)) {
                    $columns[] = $key;
                }
            }
            $columns = array_values(array_intersect($columns, $defaults['allColumns'] ?? $columns));
        }

        return $this->fromState($query, $columns, $defaults);
    }

    /**
     * Whether two snapshots show the same grid once the listing's defaults fill what they leave out.
     */
    public function matches(array $snapshot, array $other, array $defaults): bool
    {
        return $this->effective($snapshot, $defaults) === $this->effective($other, $defaults);
    }

    /**
     * Drops what this listing does not declare: unknown filters (or a value of the wrong kind), an unsortable sort
     * field, unknown columns and a search on a listing without search.
     *
     * @param array{filters: array<string, string>, sortable: array<string, bool>, columns: array<string, bool>,
     *              searchable: bool} $listing Filter keys map to their type (text, select, textRange, dateRange…).
     */
    public function restrict(array $snapshot, array $listing): array
    {
        foreach ($snapshot['filters'] ?? [] as $key => $value) {
            $type = $listing['filters'][$key] ?? null;
            $selection = is_array($value) && array_is_list($value);
            if ($type === null || ($selection && $type !== 'select-multiple')
                || (is_array($value) && !$selection) !== in_array($type, self::RANGES, true)
            ) {
                unset($snapshot['filters'][$key]);
            }
        }
        if (empty($snapshot['filters'])) {
            unset($snapshot['filters']);
        }
        if (isset($snapshot['search']) && empty($listing['searchable'])) {
            unset($snapshot['search']);
        }
        if (isset($snapshot['sorting']) && empty($listing['sortable'][$snapshot['sorting']['field']])) {
            unset($snapshot['sorting']);
        }
        if (isset($snapshot['columns'])) {
            $snapshot['columns'] = array_values(array_filter(
                $snapshot['columns'],
                static fn (string $key): bool => !empty($listing['columns'][$key])
            ));
        }

        return $snapshot;
    }

    /**
     * The grid request parameters that show a snapshot. The page size is always named, so opening a view never
     * resumes Magento's remembered working state instead.
     */
    public function toParams(array $snapshot, array $defaults): array
    {
        $params = [];
        if (!empty($snapshot['filters'])) {
            $params['filters'] = $snapshot['filters'];
        }
        if (isset($snapshot['search'])) {
            $params['search'] = $snapshot['search'];
        }
        $sorting = $snapshot['sorting'] ?? ($defaults['sorting'] ?? []);
        if ($sorting) {
            $params['sorting'] = $sorting;
        }
        $params['paging'] = ['current' => 1, 'pageSize' => (int) ($snapshot['pageSize'] ?? $defaults['pageSize'] ?? 20)];
        if (isset($snapshot['columns'])) {
            $params[UiBookmarks::COLUMNS] = $snapshot['columns'] ? implode(',', $snapshot['columns']) : '-';
        }

        return $params;
    }

    private function effective(array $snapshot, array $defaults): array
    {
        $filters = $snapshot['filters'] ?? [];
        ksort($filters);
        foreach ($filters as &$value) {
            if (is_array($value)) {
                ksort($value);
            }
        }
        unset($value);

        return [
            'filters' => $filters,
            'search' => $snapshot['search'] ?? '',
            'sorting' => $snapshot['sorting'] ?? ($defaults['sorting'] ?? []),
            'pageSize' => (int) ($snapshot['pageSize'] ?? $defaults['pageSize'] ?? 20),
            'columns' => array_values($snapshot['columns'] ?? ($defaults['columns'] ?? [])),
        ];
    }

    private function filters(mixed $filters): ?array
    {
        if (!is_array($filters) || count($filters) > self::MAX_FILTERS) {
            return null;
        }
        $clean = [];
        foreach ($filters as $key => $value) {
            if (!is_string($key) || !preg_match(self::KEY, $key)) {
                return null;
            }
            if (is_string($value)) {
                if (mb_strlen($value) > 200) {
                    return null;
                }
                if ($value !== '') {
                    $clean[$key] = $value;
                }
                continue;
            }
            if (is_array($value) && array_is_list($value) && $value) {
                $clean[$key] = ListingInput::selection($value);
                if ($clean[$key] === null) {
                    return null;
                }
                continue;
            }
            if (!is_array($value) || array_diff_key($value, ['from' => true, 'to' => true])) {
                return null;
            }
            foreach ($value as $bound => $part) {
                if (!is_string($part) || mb_strlen($part) > 32) {
                    return null;
                }
                if ($part !== '') {
                    $clean[$key][$bound] = $part;
                }
            }
        }

        return $clean;
    }
}
