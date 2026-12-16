<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponentInterface;

class ListingInput
{
    // Rows per page offered in the grid footer (Hum Backstage data grid). Any size from 1 to 999 is still accepted,
    // so a saved view with another size keeps working and shows its size beside these.
    public const PAGE_SIZES = [10, 20, 25, 50];
    // Magento's own default paging options; a listing that only declares these gets the sizes above instead.
    public const MAGENTO_PAGE_SIZES = [20, 30, 50, 100, 200];

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared listing request data helper.
    public static function postFields(UiComponentInterface $component, string $namespace): array
    {
        $context = $component->getContext();
        $fields = ['namespace' => $namespace, 'filters[placeholder]' => 'true'];
        $search = $context->getRequestParam('search', '');
        if ($search !== '') {
            $fields['search'] = $search;
        }
        foreach ($context->getRequestParam('filters', []) as $key => $value) {
            if (is_array($value)) {
                foreach ($value as $part => $bound) {
                    $fields["filters[$key][$part]"] = $bound;
                }
            } else {
                $fields["filters[$key]"] = $value;
            }
        }
        ksort($fields);

        return $fields;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared by requests, bookmarks and views.
    public static function selection(array $values): ?array
    {
        if (!array_is_list($values) || count($values) > 100) {
            return null;
        }
        foreach ($values as $value) {
            if (!is_string($value) || $value === '' || mb_strlen($value) > 200) {
                return null;
            }
        }
        return array_values(array_unique($values));
    }

    public function normalise(
        RequestInterface $request,
        array $filterAdapters = [],
        int $defaultPageSize = 20,
        bool $allowSelections = false
    ): ?array {
        $search = $request->getParam('search') ?? '';
        $values = $request->getParam('filters') ?? [];
        $sorting = $request->getParam('sorting') ?? [];
        $paging = $request->getParam('paging') ?? [];
        if (!is_string($search) || !is_array($values) || !is_array($sorting) || !is_array($paging)
            || mb_strlen($search) > 200 || count($values) > 100 || $request->getParam('filters_modifier')
        ) {
            return null;
        }
        $clean = [];
        foreach ($values as $key => $value) {
            if ($key === 'placeholder' || $value === '') {
                continue;
            }
            if (!is_string($key) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $key)) {
                return null;
            }
            if (isset($filterAdapters[$key])) {
                $adapted = $filterAdapters[$key]->normalise($value);
                if ($adapted === null) {
                    return null;
                }
                if ($adapted !== '') {
                    $clean[$key] = $adapted;
                }
                continue;
            }
            if (is_string($value) && mb_strlen($value) <= 200) {
                $clean[$key] = $value;
                continue;
            }
            if ($allowSelections && is_array($value) && $value && array_is_list($value)) {
                $clean[$key] = self::selection($value);
                if ($clean[$key] === null) {
                    return null;
                }
                continue;
            }
            if (!is_array($value) || array_diff(array_keys($value), ['from', 'to'])) {
                return null;
            }
            foreach ($value as $limit => $part) {
                if (!is_string($part) || mb_strlen($part) > 32) {
                    return null;
                }
                if ($part !== '') {
                    $clean[$key][$limit] = $part;
                }
            }
        }

        $field = $sorting['field'] ?? '';
        $direction = $sorting['direction'] ?? '';
        if ($sorting && (!is_string($field) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $field)
            || !is_string($direction) || !in_array(strtolower($direction), ['asc', 'desc'], true))
        ) {
            return null;
        }

        $size = filter_var($paging['pageSize'] ?? $defaultPageSize, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 999],
        ]);
        $page = filter_var($paging['current'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($page === false || $size === false) {
            return null;
        }

        return [
            'search' => trim($search),
            'filters' => $clean,
            'sorting' => $sorting ? ['field' => $field, 'direction' => strtolower($direction)] : [],
            'paging' => ['current' => $page, 'pageSize' => $size],
        ];
    }

    public function read(
        RequestInterface $request,
        array $columns,
        array $filters,
        bool $searchable,
        array $defaultSorting = [],
        array $filterAdapters = []
    ): ?array {
        $query = $this->normalise($request, $filterAdapters, allowSelections: true);
        if ($query === null || (!$searchable && $query['search'] !== '')
            || ($query['sorting'] && $query['sorting'] !== $defaultSorting
                && !($columns[$query['sorting']['field']]['sortable'] ?? false))
        ) {
            return null;
        }
        foreach ($query['filters'] as $key => $value) {
            $type = $filters[$key]['type'] ?? null;
            if (in_array($type, ['text', 'select', 'remoteSelect'], true) && is_string($value)) {
                continue;
            }
            if (is_array($value) && array_is_list($value)) {
                if ($type !== 'select' || empty($filters[$key]['multiple'])) {
                    return null;
                }
                continue;
            }
            if (!is_array($value) || !in_array($type, ['textRange', 'dateRange'], true)) {
                return null;
            }
            foreach ($value as $part) {
                if (!($type === 'dateRange' ? preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $part) : is_numeric($part))) {
                    return null;
                }
            }
        }

        return $query;
    }
}
