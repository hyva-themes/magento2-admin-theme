<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Hyva\AdminImprovements\Model\QuickSearch\StoreScope;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Cms\Api\BlockRepositoryInterface;
use Magento\Cms\Api\Data\BlockInterface;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Ui\Component\Filters\Type\Date;
use Magento\Ui\Component\Filters\Type\Input;
use Magento\Ui\Component\Filters\Type\Select;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\Listing\Columns\Column;

class GalleryQuery
{
    private const ENTITY_FILTERS = ['entity_type', 'category_id', 'product_id', 'page_id', 'block_id'];

    private const REMOTE_RESOURCES = [
        'product_id' => 'Magento_Catalog::products',
        'page_id' => 'Magento_Cms::page',
        'block_id' => 'Magento_Cms::block',
    ];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProductRepositoryInterface $products,
        private readonly PageRepositoryInterface $pages,
        private readonly BlockRepositoryInterface $blocks,
        private readonly StoreScope $scope
    ) {
    }

    public function normalise(array $params, array $libraries = []): ?array
    {
        $search = $params['search'] ?? '';
        $filters = $params['filters'] ?? [];
        $sorting = $params['sorting'] ?? [];
        $paging = $params['paging'] ?? [];
        $library = $params['library'] ?? '';
        $recursive = $params['recursive'] ?? null;
        $view = $params['view'] ?? null;
        if (($recursive !== null && !in_array($recursive, ['0', '1'], true))
            || ($view !== null && !in_array($view, ['grid', 'list'], true))
        ) {
            return null;
        }
        if (!is_string($search) || mb_strlen($search) > 200 || !is_array($filters) || count($filters) > 100
            || !is_array($sorting) || !is_array($paging) || ($library !== '' && !in_array($library, $libraries, true))
        ) {
            return null;
        }

        $clean = [];
        foreach ($filters as $key => $value) {
            if ($key === 'placeholder' || $value === '') {
                continue;
            }
            if (!is_string($key) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $key)) {
                return null;
            }
            if (in_array($key, self::ENTITY_FILTERS, true)) {
                $selected = $this->normaliseSelections($value);
                if ($selected === null) {
                    return null;
                }
                if ($selected) {
                    $clean[$key] = $selected;
                }
                continue;
            }
            if (is_string($value) && mb_strlen($value) <= ($key === 'path' ? 1024 : 200)) {
                $clean[$key] = $value;
                continue;
            }
            if (!is_array($value) || array_diff(array_keys($value), ['from', 'to'])) {
                return null;
            }
            foreach ($value as $limit => $date) {
                if ($date === '') {
                    continue;
                }
                if (!is_string($date) || !preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $date, $parts)
                    || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])
                ) {
                    return null;
                }
                $clean[$key][$limit] = $date;
            }
        }
        $folder = $clean['path'] ?? '';
        if (!is_string($folder) || preg_match('~(?:^|/)\.{1,2}(?:/|$)|[\\\\\x00-\x1f\x7f]~', $folder)) {
            return null;
        }

        $field = $sorting['field'] ?? '';
        $direction = $sorting['direction'] ?? '';
        if ($sorting && (!is_string($field) || !is_string($direction))) {
            return null;
        }
        $page = filter_var($paging['current'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $size = isset($paging['pageSize']) ? filter_var($paging['pageSize'], FILTER_VALIDATE_INT) : null;
        if ($page === false || $size === false) {
            return null;
        }

        return [
            'search' => trim($search),
            'filters' => $clean,
            'sorting' => $sorting ? ['field' => $field, 'direction' => strtolower($direction)] : [],
            'paging' => ['current' => $page, 'pageSize' => $size],
        ] + ($library !== '' ? ['library' => $library] : []) + ($recursive !== null ? ['recursive' => $recursive] : [])
            + ($view !== null ? ['view' => $view] : []);
    }

    public function sortOptions(Columns $columns): array
    {
        $options = [];
        $fields = $columns->getChildComponents();
        foreach ($fields as $column) {
            $config = $column->getData('config');
            $field = $config['sort_by']['field'] ?? '';
            $direction = $config['sort_by']['direction'] ?? 'asc';
            $target = $fields[$field] ?? null;
            if ($target instanceof Column && $target->getData('config/sortable') !== false
                && !empty($config['label']) && in_array($direction, ['asc', 'desc'], true)
            ) {
                $options[] = ['label' => (string) $config['label'], 'field' => $field, 'direction' => $direction];
            }
        }
        return $options;
    }

    public function supportsSort(array $sorting, array $options): bool
    {
        foreach ($options as $option) {
            if ($option['field'] === $sorting['field'] && $option['direction'] === $sorting['direction']) {
                return true;
            }
        }
        return false;
    }

    public function supportsInput(array $values, array $components): bool
    {
        foreach ($values as $key => $value) {
            $component = $components[$key] ?? null;
            $resource = self::REMOTE_RESOURCES[$key] ?? null;
            if ($resource !== null && !$this->authorization->isAllowed($resource)) {
                return false;
            }
            $valid = match (true) {
                in_array($key, self::ENTITY_FILTERS, true) => $component instanceof Select && is_array($value),
                $component instanceof Date => is_array($value),
                $component instanceof Select, $component instanceof Input => is_string($value),
                default => false,
            };
            if (!$valid) {
                return false;
            }
        }
        return true;
    }

    public function filters(array $components): ?array
    {
        $filters = [];
        foreach ($components as $key => $component) {
            if ($key === 'path') {
                continue;
            }
            $resource = self::REMOTE_RESOURCES[$key] ?? null;
            if ($resource !== null && !$this->authorization->isAllowed($resource)) {
                continue;
            }
            $config = $component->getData('config');
            $type = match (true) {
                $component instanceof Date && ($config['rangeType'] ?? '') === 'date' => 'dateRange',
                $component instanceof Select && !empty($config['searchUrl']) && $resource !== null => 'remoteSelect',
                $component instanceof Select && empty($config['searchUrl']) && in_array($config['component'] ?? '', [
                    'Magento_Ui/js/form/element/select', 'Magento_Ui/js/form/element/ui-select',
                    'Magento_Catalog/js/components/new-category',
                ], true) => 'select',
                $component instanceof Input && isset($config['valueMap']['true'], $config['label']) => 'select',
                $component instanceof Input && ($config['component'] ?? '') === 'Magento_Ui/js/form/element/abstract'
                    => 'text',
                default => null,
            };
            if ($type === null) {
                return null;
            }
            $options = $type === 'select' ? $this->flattenOptions((array) ($config['options'] ?? [])) : [];
            if ($type === 'select' && $component instanceof Input) {
                $options = [['value' => (string) $config['valueMap']['true'], 'label' => (string) __('Yes')]];
            }
            $filters[$key] = [
                'key' => $key,
                'label' => (string) ($config['label'] ?? $key),
                'type' => $type,
                'options' => $options,
                'caption' => (string) ($config['caption'] ?? __('Any')),
                'sortOrder' => (int) ($config['sortOrder'] ?? 0),
                'multiple' => in_array($key, self::ENTITY_FILTERS, true),
            ];
            if ($type === 'remoteSelect') {
                $filters[$key] += [
                    'searchUrl' => (string) $config['searchUrl'],
                    'validationUrl' => (string) ($config['validationUrl'] ?? ''),
                    'placeholder' => (string) ($config['filterPlaceholder'] ?? __('Search options')),
                ];
            }
        }
        uasort($filters, static fn (array $a, array $b): int => $a['sortOrder'] <=> $b['sortOrder']);
        return $filters;
    }

    public function supportsFilters(array $values, array $filters): bool
    {
        unset($values['path']);
        foreach ($values as $key => $value) {
            $filter = $filters[$key] ?? [];
            $valid = match ($filter['type'] ?? '') {
                'text' => is_string($value),
                'select' => !array_diff((array) $value, array_column($filter['options'], 'value')),
                'dateRange' => is_array($value),
                'remoteSelect' => $this->validEntityIds($value),
                default => false,
            };
            if (!$valid) {
                return false;
            }
        }
        return true;
    }

    public function withSelectedOptions(array $filters, array $values): array
    {
        $allowed = null;
        foreach ($values as $key => $selected) {
            if (($filters[$key]['type'] ?? '') !== 'remoteSelect') {
                continue;
            }
            [$stores, $websites] = $allowed ??= $this->scope->allowedIds(null);
            foreach ($selected as $value) {
                try {
                    $label = match ($key) {
                        'product_id' => $this->productLabel((int) $value, $websites),
                        'page_id' => $this->contentLabel($this->pages->getById((int) $value), $stores),
                        'block_id' => $this->contentLabel($this->blocks->getById((int) $value), $stores),
                    };
                    $filters[$key]['options'][] = ['value' => $value, 'label' => $label ?? $value];
                } catch (NoSuchEntityException) {
                    continue;
                }
            }
        }
        return $filters;
    }

    private function productLabel(int $id, ?array $websites): ?string
    {
        $product = $this->products->getById($id);
        return $websites === null || array_intersect(array_map('intval', (array) $product->getWebsiteIds()), $websites)
            ? (string) $product->getName()
            : null;
    }

    private function contentLabel(PageInterface|BlockInterface $content, ?array $stores): ?string
    {
        $assigned = array_map('intval', (array) $content->getStores());
        return $stores === null || ($stores && (in_array(0, $assigned, true) || array_intersect($assigned, $stores)))
            ? (string) $content->getTitle()
            : null;
    }

    private function normaliseSelections(mixed $value): ?array
    {
        $selected = is_string($value) ? [$value] : $value;
        if (!is_array($selected) || !array_is_list($selected) || count($selected) > 100) {
            return null;
        }
        foreach ($selected as $option) {
            if (!is_string($option) || mb_strlen($option) > 200) {
                return null;
            }
        }
        return array_values(array_diff(array_unique($selected), ['']));
    }

    private function validEntityIds(array $ids): bool
    {
        foreach ($ids as $id) {
            if (!preg_match('/\A[1-9][0-9]{0,9}\z/', $id)) {
                return false;
            }
        }
        return true;
    }

    private function flattenOptions(array $source, string $prefix = ''): array
    {
        $options = [];
        foreach ($source as $option) {
            $label = $prefix . trim((string) ($option['label'] ?? ''));
            $value = $option['value'] ?? '';
            $children = $option['optgroup'] ?? (is_array($value) ? $value : []);
            if (is_scalar($value) && (string) $value !== '') {
                $options[] = ['value' => (string) $value, 'label' => $label];
            }
            if ($children) {
                array_push($options, ...$this->flattenOptions($children, $label . ' / '));
            }
        }
        return $options;
    }
}
