<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Column\Filter;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Url\EncoderInterface;

class LegacyGridInput
{
    public function __construct(
        private readonly ListingInput $input,
        private readonly ResolverInterface $locale,
        private readonly EncoderInterface $encoder,
        private readonly LegacyFilterTypes $filterTypes,
        private readonly array $encodedFilterGrids = []
    ) {
    }

    public function requestParams(Grid $grid, Http $request, array $columns, array $filters): ?array
    {
        $params = $this->input->read($request, $columns, $filters, false);
        if ($params === null) {
            return null;
        }

        $changes = [];
        if (in_array($request->getParam('grid_reset'), ['1', 1], true)) {
            $changes[$grid->getVarNameFilter()] = [];
            $changes[$grid->getVarNamePage()] = 1;
        } elseif ($request->getParam('filters') !== null) {
            $values = $this->stockFilters($params['filters'], $filters);
            if ($values === null || !$this->convertsSameDates($grid, $values, $params['filters'], $filters)) {
                return null;
            }
            $changes[$grid->getVarNameFilter()] = $values && in_array($grid->getNameInLayout(), $this->encodedFilterGrids, true)
                ? $this->encoder->encode(http_build_query($values, '', '&', PHP_QUERY_RFC3986))
                : $values;
            $changes[$grid->getVarNamePage()] = 1;
        }
        if ($params['sorting']) {
            $changes[$grid->getVarNameSort()] = $params['sorting']['field'];
            $changes[$grid->getVarNameDir()] = $params['sorting']['direction'];
        }
        if ($request->getParam('paging') !== null) {
            $changes[$grid->getVarNamePage()] = $params['paging']['current'];
            $changes[$grid->getVarNameLimit()] = $params['paging']['pageSize'];
        }

        return $changes;
    }

    /**
     * A date filter with its own conversion receives the stock input; its conversion must read the chosen days.
     */
    private function convertsSameDates(Grid $grid, array $values, array $days, array $filters): bool
    {
        foreach ($values as $name => $value) {
            $column = $filters[$name]['type'] === 'dateRange' ? $grid->getColumn($name) : null;
            $filter = $column ? $column->getFilter() : null;
            if ($filter instanceof Filter\AbstractFilter && $this->filterTypes->convertsOwnDates($filter)
                && !$this->filterTypes->readsSameDates($filter, $value, $days[$name])
            ) {
                return false;
            }
        }

        return true;
    }

    public function getState(Grid $grid, array $columns, array $filters): array
    {
        $sortable = $grid->getParam($grid->getVarNameSort(), $grid->getData('default_sort'));
        $direction = $grid->getParam($grid->getVarNameDir(), $grid->getData('default_dir'));
        if ($sortable === null && $grid instanceof Grid\Extended) {
            foreach ($columns as $key => $column) {
                if (!$column['sortable']) {
                    continue;
                }
                $prepared = $grid->getColumn($key);
                $applied = $prepared ? $prepared->getDir() : null;
                if (in_array($applied, ['asc', 'desc'], true)) {
                    $sortable = $key;
                    $direction = $applied;
                    break;
                }
            }
        }
        $sorting = is_string($sortable) && ($columns[$sortable]['sortable'] ?? false)
            ? [
                'field' => $sortable,
                'direction' => strtolower((string) $direction) === 'desc' ? 'desc' : 'asc',
            ]
            : [];
        $collection = $grid->getCollection();

        return [
            'search' => '',
            'filters' => $this->appliedFilters($grid, $filters),
            'sorting' => $sorting,
            'paging' => ['current' => (int) $collection->getCurPage(), 'pageSize' => (int) $collection->getPageSize()],
        ];
    }

    public function stockFilters(array $values, array $filters): ?array
    {
        foreach ($values as $name => $value) {
            if ($filters[$name]['type'] !== 'dateRange') {
                continue;
            }
            $formatter = $this->dateFormatter();
            $formatter->setPattern(preg_replace('/(?<!y)y{1,2}(?!y)/', 'yyyy', $formatter->getPattern()));
            foreach ($value as $boundary => $iso) {
                $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $iso, new \DateTimeZone('UTC'));
                if (!$date || $date->format('Y-m-d') !== $iso || ($formatted = $formatter->format($date)) === false) {
                    return null;
                }
                $value[$boundary] = $formatted;
            }
            $values[$name] = $value + ['locale' => $this->locale->getLocale()];
        }

        return $values;
    }

    private function appliedFilters(Grid $grid, array $filters): array
    {
        $values = [];
        foreach ($filters as $key => $definition) {
            $value = $grid->getColumn($key)->getFilter()->getValue();
            if (is_scalar($value) && $value !== '') {
                $values[$key] = (string) $value;
            } elseif (is_array($value)) {
                foreach (array_intersect_key($value, ['from' => true, 'to' => true]) as $boundary => $part) {
                    if ($definition['type'] === 'dateRange') {
                        $part = $this->dateValue($value['orig_' . $boundary] ?? $part, isset($value['locale']));
                    }
                    if (is_scalar($part) && $part !== '') {
                        $values[$key][$boundary] = (string) $part;
                    }
                }
            }
        }

        return $values;
    }

    private function dateValue(mixed $value, bool $localised): ?string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format('Y-m-d');
        }
        if (!is_string($value) || $value === '') {
            return null;
        }
        if (!$localised) {
            return preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) ? $value : null;
        }
        $time = $this->dateFormatter()->parse($value);

        return $time !== false ? gmdate('Y-m-d', $time) : null;
    }

    private function dateFormatter(): \IntlDateFormatter
    {
        return new \IntlDateFormatter($this->locale->getLocale(), \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE, 'UTC');
    }
}
