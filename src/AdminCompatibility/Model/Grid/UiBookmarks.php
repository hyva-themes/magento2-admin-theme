<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Ui\Component\Bookmark;
use Magento\Ui\Component\Filters;
use Magento\Ui\Component\Filters\Type\Date;
use Magento\Ui\Component\Filters\Type\DateRange;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class UiBookmarks
{
    public const VIEW = 'hyva_grid_view';
    public const COLUMNS = 'hyva_grid_columns';

    public const DEFAULT = 'default';
    public const CURRENT = 'current';

    private array $listingRequests = [];

    public function __construct(
        private readonly UrlInterface $urls,
        private readonly ResolverInterface $locale,
        private readonly TimezoneInterface $timezone
    ) {
    }

    public function read(Bookmark $bookmark, RequestInterface $request, string $namespace): array
    {
        $config = $bookmark->getConfiguration();
        $save = $this->urls->getUrl('mui/bookmark/save');
        $delete = $this->urls->getUrl('mui/bookmark/delete');
        $storage = $config['storageConfig'] ?? [];
        if (($config['component'] ?? '') !== 'Magento_Ui/js/grid/controls/bookmarks/bookmarks'
            || !empty($config['componentDisabled']) || !($config['visible'] ?? true)
            || ($storage['namespace'] ?? '') !== '${ $.ns }'
            || ($storage['saveUrl'] ?? '') !== $save || ($storage['deleteUrl'] ?? '') !== $delete
        ) {
            return [];
        }

        $views = [];
        foreach ((array) ($config['views'] ?? []) as $id => $view) {
            if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9_-]{1,64}\z/', $id)
                || $id === self::CURRENT || !is_array($view['data'] ?? null) || !is_string($view['label'] ?? null)
            ) {
                continue;
            }
            $views[$id] = [
                'label' => $view['label'],
                'editable' => $id !== self::DEFAULT && (bool) ($view['editable'] ?? true),
                'data' => $view['data'],
            ];
        }
        $views = [self::DEFAULT => $views[self::DEFAULT] ?? [
            'label' => (string) __('Default View'), 'editable' => false, 'data' => [],
        ]] + $views;
        $requested = $request->getParam(self::VIEW, self::CURRENT);
        $resume = $requested === self::CURRENT;
        $index = $resume ? ($config['activeIndex'] ?? self::DEFAULT) : $requested;
        if (!is_string($index) || !isset($views[$index])) {
            $index = self::DEFAULT;
        }
        $working = $resume && is_array($config[self::CURRENT] ?? null);
        $data = $working ? $config[self::CURRENT] : $views[$index]['data'];

        return [
            'index' => $index,
            'state' => $working ? self::CURRENT : $index,
            'views' => $views,
            'namespace' => $namespace,
            'save' => $save,
            'delete' => $delete,
            'data' => $data,
        ];
    }

    public function selectedColumns(RequestInterface $request): ?array
    {
        $selection = $request->getParam(self::COLUMNS);
        return is_string($selection) && strlen($selection) <= 6000
            ? array_fill_keys(explode(',', $selection), true) : null;
    }

    public function rememberListing(string $namespace, array $adapters, int $pageSize): void
    {
        $this->listingRequests[$namespace] = ['adapters' => $adapters, 'pageSize' => $pageSize];
    }

    public function listingRequest(string $namespace): ?array
    {
        return $this->listingRequests[$namespace] ?? null;
    }

    public function originalState(
        array $data,
        Columns $columns,
        ?Filters $filters,
        ?array $query,
        ?array $selection,
        array $adapters
    ): array {
        $definitions = [];
        $fields = $filters?->getChildComponents() ?? [];
        $children = $columns->getChildComponents();
        foreach ($query['filters'] ?? [] as $name => $value) {
            $field = $fields[$name] ?? $children[$name] ?? null;
            if (!$field) {
                continue;
            }
            if (isset($adapters[$name])) {
                $definitions[$name] = $adapters[$name]->getFilter($field, $value);
                continue;
            }
            $filter = $field->getData('config/filter');
            if ($field instanceof Date || $field instanceof DateRange
                || (is_array($filter) ? ($filter['filterType'] ?? null) : $filter) === 'dateRange'
            ) {
                $definitions[$name] = ['type' => 'dateRange'];
            }
        }
        if ($query !== null) {
            $data = $this->applyQuery($data, $query, $definitions);
        }
        foreach ($children as $column) {
            $name = $column->getName();
            $config = $column->getConfiguration();
            if ($column instanceof Selection || !empty($config['componentDisabled'])) {
                continue;
            }
            if ($selection !== null && ($config['controlVisibility'] ?? true)
                && ($config['component'] ?? '') !== 'Magento_Ui/js/grid/columns/actions'
            ) {
                $data['columns'][$name]['visible'] = isset($selection[$name]);
            }
            if ($query !== null) {
                $data['columns'][$name]['sorting'] = ($query['sorting']['field'] ?? null) === $name
                    ? $query['sorting']['direction'] : false;
            }
        }
        return $data;
    }

    public function query(array $data, bool $resume = false, array $filterAdapters = [], array $multiple = []): ?array
    {
        $sorting = [];
        foreach ((array) ($data['columns'] ?? []) as $key => $column) {
            $direction = $column['sorting'] ?? false;
            if (in_array($direction, ['asc', 'desc'], true)) {
                $sorting = ['field' => $key, 'direction' => $direction];
                break;
            }
        }
        $filters = [];
        $applied = $data['filters']['applied'] ?? [];
        if (!is_array($applied)) {
            return null;
        }
        foreach ($applied as $key => $value) {
            if ($key === 'placeholder' || $value === '' || $value === null || $value === []) {
                continue;
            }
            if (isset($filterAdapters[$key])) {
                $value = $filterAdapters[$key]->normalise($value);
                if ($value === null) {
                    return null;
                }
                if ($value !== '') {
                    $filters[$key] = $value;
                }
            } elseif (isset($multiple[$key]) && is_array($value)) {
                $filters[$key] = ListingInput::selection($value);
                if ($filters[$key] === null) {
                    return null;
                }
            } elseif (is_array($value)) {
                if (array_diff_key($value, ['from' => true, 'to' => true])) {
                    return null;
                }
                foreach ($value as $bound => $part) {
                    if ($part === '' || $part === null) {
                        continue;
                    }
                    if (!is_scalar($part)) {
                        return null;
                    }
                    $filters[$key][$bound] = $this->parseRange((string) $part);
                }
            } elseif (is_scalar($value)) {
                $filters[$key] = (string) $value;
            } else {
                return null;
            }
        }
        $size = (int) ($data['paging']['pageSize'] ?? 20);

        return [
            'filters' => $filters,
            'search' => $data['search']['value'] ?? '',
            'sorting' => $sorting,
            'paging' => [
                'current' => $resume ? max(1, (int) ($data['paging']['current'] ?? 1)) : 1,
                'pageSize' => $size,
            ],
        ];
    }

    public function order(array $columns, array $data): array
    {
        $positions = array_filter((array) ($data['positions'] ?? []), 'is_int');
        asort($positions, SORT_NUMERIC);
        return array_replace(array_intersect_key($positions, $columns), $columns);
    }

    public function snapshot(array $data, array $query, array $columns, array $filters): array
    {
        $query['paging']['current'] = 1;
        $data = $this->applyQuery($data, $query, $filters);
        foreach ($columns as $key => $column) {
            $data['columns'][$key]['visible'] = $column['visible'];
            $data['columns'][$key]['sorting'] = ($query['sorting']['field'] ?? null) === $key
                ? $query['sorting']['direction']
                : false;
        }

        return $data;
    }

    private function applyQuery(array $data, array $query, array $filters): array
    {
        $data['search']['value'] = $query['search'];
        $data['paging']['current'] = $query['paging']['current'];
        $data['paging']['pageSize'] = $data['paging']['value'] = $query['paging']['pageSize'];
        $applied = $query['filters'];
        foreach ($applied as $key => &$value) {
            $type = $filters[$key]['type'] ?? null;
            if ($type === 'remoteSelect') {
                $value = $filters[$key]['selected'];
            } elseif ($type === 'dateRange' && is_array($value)) {
                foreach ($value as &$part) {
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $part, new \DateTimeZone('UTC'));
                    if ($date) {
                        $part = $this->dateFormat()->format($date) ?: $part;
                    }
                }
                unset($part);
            }
        }
        unset($value);
        $data['filters']['applied'] = ['placeholder' => true] + $applied;
        return $data;
    }

    private function parseRange(string $part): string
    {
        if (is_numeric($part) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $part)) {
            return $part;
        }
        $offset = 0;
        $timestamp = $this->dateFormat()->parse($part, $offset);
        return $timestamp !== false && $offset === mb_strlen($part) ? gmdate('Y-m-d', $timestamp) : $part;
    }

    private function dateFormat(): \IntlDateFormatter
    {
        $format = new \IntlDateFormatter(
            $this->locale->getLocale(),
            \IntlDateFormatter::SHORT,
            \IntlDateFormatter::NONE,
            'UTC',
            \IntlDateFormatter::GREGORIAN,
            $this->timezone->getDateFormat()
        );
        $format->setLenient(false);
        return $format;
    }
}
