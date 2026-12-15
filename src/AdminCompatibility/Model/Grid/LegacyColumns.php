<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Grid\Column\LegacyFrameRendererInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\LegacyFilterCallbackInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\LegacyRendererInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\LegacyRowLinkRendererInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\LegacySelectFilterInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\LegacyTextFilterInterface;
use Hyva\AdminCompatibility\Model\Grid\Column\PreparedHtmlColumn;
use Hyva\AdminCompatibility\Model\Grid\Column\PreparedTextColumn;
use Magento\Backend\Block\Dashboard\Searches\Renderer\Searchquery;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Grid\Column;
use Magento\Backend\Block\Widget\Grid\Column\Filter;
use Magento\Backend\Block\Widget\Grid\Column\Renderer;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Framework\DataObject;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\Phrase;
use Magento\Store\Model\System\Store as SystemStore;

class LegacyColumns
{
    private const RENDERERS = [
        Renderer\Text::class => 'text',
        Renderer\Longtext::class => 'text',
        Renderer\Number::class => 'text',
        Renderer\Date::class => 'text',
        Renderer\Datetime::class => 'text',
        Renderer\Country::class => 'text',
        Renderer\Currency::class => 'text',
        Renderer\Price::class => 'text',
        Renderer\Options::class => 'options',
        Renderer\Options\Extended::class => 'options',
        Renderer\Action::class => 'actions',
        Searchquery::class => 'text',
    ];

    private const MONEY_RENDERERS = [Renderer\Currency::class, Renderer\Price::class];

    private const FILTERS = [
        Filter\Text::class => 'text',
        Filter\Select::class => 'select',
        Filter\Select\Extended::class => 'select',
        Filter\Store::class => 'select',
        Filter\Country::class => 'select',
        Filter\Range::class => 'textRange',
        Filter\Date::class => 'dateRange',
        Filter\Datetime::class => 'dateRange',
    ];

    private readonly array $renderers;

    public function __construct(
        private readonly SystemStore $systemStore,
        private readonly CountryCollectionFactory $countries,
        PreparedTextColumn $preparedText,
        PreparedHtmlColumn $preparedHtml,
        private readonly LegacyFilterTypes $filterTypes,
        array $renderers = [],
        private readonly array $getters = []
    ) {
        // Prepared HTML is the last resort for cells no dedicated adapter understands.
        $this->renderers = $renderers + ['prepared_text' => $preparedText, 'prepared_html' => $preparedHtml];
    }

    public function translate(Grid $grid, bool $withMassAction = false, ?array $requested = null): ?array
    {
        $columns = $filters = $actions = [];
        $rowLinkHandled = false;
        $showFilters = $grid instanceof Grid\Extended ? $grid->getFilterVisibility() : $grid->getColumnSet()->isFilterVisible();
        foreach ($grid->getColumns() as $key => $column) {
            if ($requested !== null && !in_array($key, $requested, true)) {
                continue;
            }
            if (!$column instanceof Column || $column->getEditable() || $column->isGrouped()) {
                return null;
            }
            if ($withMassAction && $key === 'massaction' && $column->getType() === 'massaction' && $column->getIsSystem()) {
                continue;
            }
            $column->setId($key)->setGrid($grid);
            $rendererClass = $this->className($column->getRenderer());
            if ($rendererClass === Renderer\Longtext::class
                && (($column->hasEscape() && !$column->getEscape())
                    || ($column->getNl2br() && (!$column->getEscape() || $column->getFormat())))
            ) {
                return null;
            }
            $hasFrame = (bool) $column->getFrameCallback();
            $kind = $hasFrame ? null : (self::RENDERERS[$rendererClass] ?? null);
            $getter = $column->getGetter();
            $adapter = $kind === null ? $this->getAdapter($column, $hasFrame) : null;
            if ($kind === null && $adapter === null) {
                return null;
            }
            $filter = $column->getFilter();
            // PHP 8.5 deprecates null offsets, and a null adapter must not reach a renderer keyed ''.
            $rendererAdapter = $adapter === null ? null : ($this->renderers[$adapter] ?? null);
            // A getter di.xml names for the grid column reads a display value, so it cannot sort or filter.
            $knownGetter = $getter && ($kind === 'text' || $rendererAdapter !== null)
                && ($this->getters[$this->className($grid)][$key] ?? null) === $getter
                && !($showFilters && $filter) && !($column->getSortable() ?? true);
            if ($getter ? !$knownGetter && ($kind !== 'actions' || !is_string($getter) || !preg_match('/\Aget[A-Z][A-Za-z0-9]*\z/', $getter))
                : !$column->getIndex() && ($rendererAdapter === null || ($showFilters && $filter) || ($column->getSortable() ?? true))
            ) {
                return null;
            }
            $filterClass = $filter ? $this->className($filter) : null;
            $filterType = $filterClass === null ? null : (self::FILTERS[$filterClass] ?? null);
            $filterOptions = null;
            if ($filterType === null && $filter) {
                [$filterType, $filterOptions] = $this->filterTypes->resolve($filter) ?? [null, null];
            }
            if ($filterType === null && $filter && $rendererAdapter instanceof LegacyTextFilterInterface
                && $rendererAdapter->supportsTextFilter($filter)
            ) {
                $filterType = 'text';
            }
            $customOptions = $filterOptions;
            $rowLinkHandled = $rowLinkHandled || $rendererAdapter instanceof LegacyRowLinkRendererInterface;
            // Magento applies a condition callback to the value its own filter input submits.
            if ($column->getFilterConditionCallback() && !$rendererAdapter instanceof LegacyFilterCallbackInterface
                && ($filterType === null || !$showFilters)
            ) {
                return null;
            }
            if ($filter && $filterType === null) {
                $customOptions = $rendererAdapter instanceof LegacySelectFilterInterface
                    ? $rendererAdapter->filterOptions($filter) : null;
                if ($customOptions === null) {
                    return null;
                }
                $filterType = 'select';
            }
            $storeFilter = $filterClass === Filter\Store::class;
            $countryFilter = $filterClass === Filter\Country::class;
            $options = match ($filterClass) {
                Filter\Store::class => $this->storeOptions($column),
                Filter\Country::class => $this->countries->create()->toOptionArray(false),
                default => $customOptions ?? ($kind === 'options' || $filterType === 'select' ? $this->options($column) : []),
            };
            if ($options === null) {
                return null;
            }
            if ($kind === 'actions') {
                $actions[$key] = $this->actions($column);
                if ($actions[$key] === null || $filter) {
                    return null;
                }
            }
            $label = (string) $column->getHeader();
            $columns[$key] = [
                'key' => $key,
                'label' => $label,
                'cell' => $adapter === null ? ($kind === 'actions' ? 'actions' : 'text') : $this->renderers[$adapter]->getCell(),
                'rendererAdapter' => $adapter,
                // Money lines up on the end edge with tabular figures (DataGrid cell types).
                'numeric' => !$hasFrame && in_array($rendererClass, self::MONEY_RENDERERS, true),
                'choices' => $storeFilter || $countryFilter || $customOptions !== null ? [] : $options,
                'sortable' => $kind !== 'actions' && (bool) ($grid->getSortable() ?? true)
                    && (bool) ($column->getSortable() ?? true),
            ];
            if ($filter && $showFilters) {
                $groups = in_array($filterClass, [Filter\Select::class, Filter\Select\Extended::class], true)
                    ? $column->getOptionGroups() : null;
                if ($groups && !is_array($groups)) {
                    return null;
                }
                $filterOptions = $groups ? $this->filterOptionGroups($groups) : $options;
                if ($filterOptions === null) {
                    return null;
                }
                $filters[$key] = [
                    'key' => $key,
                    'label' => $label,
                    'type' => $filterType,
                    'options' => $filterOptions,
                    'caption' => (string) match (true) {
                        $storeFilter && $column->getStoreAll() => __('All Store Views'),
                        $countryFilter => __('All Countries'),
                        default => __('Any'),
                    },
                ];
            }
        }

        return $columns ? ['columns' => $columns, 'filters' => $filters, 'actions' => $actions, 'rowLinkHandled' => $rowLinkHandled] : null;
    }

    public function value(Column $column, DataObject $item, array $metadata): string|array|null
    {
        $adapter = $this->renderers[$metadata['rendererAdapter'] ?? ''] ?? null;
        if ($adapter !== null) {
            return $adapter->value($column, $item);
        }
        if ($metadata['choices']) {
            $value = $item->getData($column->getIndex()) ?? '';
            if (is_array($value)) {
                if (array_filter($value, static fn (mixed $part): bool => $part !== null && !is_scalar($part))) {
                    return null;
                }

                return array_values(array_filter($value, static fn (mixed $part): bool => $part !== null));
            }

            return is_scalar($value) ? (string) $value : null;
        }

        $renderer = $column->getRenderer();
        if ($this->className($renderer) === Searchquery::class) {
            $value = $item->getData($column->getIndex());
            return is_scalar($value) || $value === null ? (string) $value : null;
        }
        if (in_array($this->className($renderer), [Renderer\Text::class, Renderer\Longtext::class], true)
            && ($column->getTruncate() || $column->getNl2br()) && $column->getEscape() && !$column->getFormat()
        ) {
            $value = $item->getData($column->getIndex());

            return $value === null || is_scalar($value) ? (string) $value : null;
        }
        if ($this->className($renderer) === Renderer\Text::class && is_string($column->getFormat())
            && preg_match_all('/\$([a-z0-9_]+)/i', $column->getFormat(), $placeholders)
        ) {
            $missing = array_filter($placeholders[1], static fn (string $key): bool => $item->getData($key) === null);
            if ($missing) {
                $item = (clone $item)->addData(array_fill_keys($missing, ''));
            }
        }
        $value = $renderer->render($item);
        // Magento grids mark a missing value with a `--` default (the price rules' To date); show it as empty, like
        // every other empty cell.
        if ($value === null || ($column->getDefault() === '--' && trim((string) $value) === '--')) {
            return '';
        }

        return is_scalar($value) || $value instanceof Phrase
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento markup before rendering it as plain text.
            ? html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : null;
    }

    public function rowActions(Column $column, DataObject $item, array $actions): ?array
    {
        $getter = $column->getGetter();
        $value = $getter ? $item->{$getter}() : $item->getData($column->getIndex());
        if (!is_scalar($value)) {
            return null;
        }
        $result = [];
        foreach ($actions as $key => $action) {
            $params = [$action['field'] => $value] + ($action['url']['params'] ?? []);
            $result[$key] = [
                'href' => $column->getUrl($action['url']['base'], $params),
                'label' => $action['caption'],
            ];
        }

        return $result;
    }

    private function options(Column $column): ?array
    {
        $options = [];
        foreach ((array) $column->getOptions() as $key => $option) {
            if ($column instanceof Column\Extended && (is_scalar($option) || $option instanceof Phrase)) {
                $option = ['value' => $key, 'label' => $option];
            }
            if (!is_array($option) || !is_scalar($option['value'] ?? null)
                || (!is_scalar($option['label'] ?? null) && !(($option['label'] ?? null) instanceof Phrase))
            ) {
                return null;
            }
            $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
        }

        return $options;
    }

    private function filterOptionGroups(array $options, bool $allowGroups = true): ?array
    {
        $prepared = [];
        foreach ($options as $option) {
            if (!is_array($option) || !array_key_exists('value', $option)
                || (!is_scalar($option['label'] ?? null) && !(($option['label'] ?? null) instanceof Phrase))
            ) {
                return null;
            }
            $value = $option['value'];
            if (is_array($value) && $allowGroups) {
                $value = $this->filterOptionGroups($value, false);
                if ($value === null) {
                    return null;
                }
                if ($value === []) {
                    continue;
                }
            } elseif ($value === null) {
                continue;
            } elseif (is_scalar($value)) {
                $value = (string) $value;
            } else {
                return null;
            }
            $prepared[] = ['label' => (string) $option['label'], 'value' => $value];
        }

        return $prepared;
    }

    private function storeOptions(Column $column): array
    {
        $options = $this->systemStore->getStoreValuesForForm();
        if ($column->getDisplayDeleted()) {
            $options[] = ['label' => __('[ deleted ]'), 'value' => '_deleted_'];
        }

        return $options;
    }

    private function actions(Column $column): ?array
    {
        $actions = $column->getActions();
        if (!is_array($actions) || !$actions) {
            return null;
        }
        foreach ($actions as $action) {
            if (!is_array($action) || array_diff_key($action, ['caption' => true, 'field' => true, 'url' => true])
                || (!is_string($action['caption'] ?? null) && !(($action['caption'] ?? null) instanceof Phrase))
                || !is_string($action['field'] ?? null) || !preg_match('/\A[a-zA-Z0-9_]+\z/', $action['field'])
                || !is_array($action['url'] ?? null) || array_diff_key($action['url'], ['base' => true, 'params' => true])
                || !is_string($action['url']['base'] ?? null)
                || !preg_match('~\A[\w*]+/[\w*]+/[\w*]+\z~', $action['url']['base'])
                || !$this->validActionParams($action['url']['params'] ?? [])
            ) {
                return null;
            }
        }

        return $actions;
    }

    private function validActionParams(mixed $params): bool
    {
        if (!is_array($params)) {
            return false;
        }
        foreach ($params as $key => $value) {
            if (!is_string($key) || !preg_match('/\A[a-zA-Z][a-zA-Z0-9_]*\z/', $key)
                || ($value !== null && !is_int($value) && !is_string($value))
            ) {
                return false;
            }
        }
        return true;
    }

    private function className(object $block): string
    {
        return $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
    }

    private function getAdapter(Column $column, bool $hasFrame): ?string
    {
        foreach ($this->renderers as $key => $adapter) {
            if ($adapter instanceof LegacyRendererInterface
                && (!$hasFrame || $adapter instanceof LegacyFrameRendererInterface)
                && $adapter->supports($column)
            ) {
                return (string) $key;
            }
        }

        return null;
    }
}
