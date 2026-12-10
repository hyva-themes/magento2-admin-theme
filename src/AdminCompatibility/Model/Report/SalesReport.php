<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Report;

use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Currency as BackendCurrency;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Longtext;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Number;
use Magento\Backend\Block\Widget\Grid\Column\Renderer\Text;
use Magento\Backend\Block\Widget\Grid\ColumnSet;
use Magento\Backend\Block\Widget\Grid\Export;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\Element\Date as DateField;
use Magento\Framework\Data\Form\Element\Multiselect;
use Magento\Framework\DataObject;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\Template;
use Magento\Reports\Block\Adminhtml\Filter\Form;
use Magento\Reports\Block\Adminhtml\Grid as PeriodGrid;
use Magento\Reports\Block\Adminhtml\Grid\AbstractGrid;
use Magento\Reports\Block\Adminhtml\Grid\Column\Renderer\Currency;
use Magento\Reports\Block\Adminhtml\Sales\Grid\Column\Renderer\Date;
use Magento\Reports\Model\ResourceModel\Report\Collection as PeriodCollection;

class SalesReport implements ArgumentInterface
{
    public const FIELD_TYPES = [
        'report_type' => 'select',
        'period_type' => 'select',
        'from' => 'date',
        'to' => 'date',
        'show_order_statuses' => 'select',
        'order_statuses' => 'multiselect',
        'show_empty_rows' => 'select',
        'show_actual_columns' => 'select',
        'price_rule_type' => 'select',
        'rules_list' => 'multiselect',
    ];

    private const TEXT_RENDERERS = [
        Date::class, Currency::class, BackendCurrency::class, Number::class, Text::class, Longtext::class,
    ];

    private const DEPENDENCIES = [
        'order_statuses' => 'show_order_statuses',
        'rules_list' => 'price_rule_type',
    ];

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ResolverInterface $locale
    ) {
    }

    public function fields(Form $form): ?array
    {
        if (!$form->getFilterData() instanceof DataObject) {
            $form->setFilterData(new DataObject());
        }
        $this->prepare($form);
        $fieldset = $form->getForm()->getElement('base_fieldset');
        if (!$fieldset || $form->getForm()->getElements()->count() !== 1) {
            return null;
        }

        $fields = [];
        foreach ($fieldset->getElements() as $element) {
            $name = rtrim((string) $element->getName(), '[]');
            $type = match (true) {
                $element instanceof DateField => 'date',
                $element instanceof Multiselect => 'multiselect',
                default => $element->getType(),
            };
            if ($name === 'store_ids' && $type === 'hidden') {
                continue;
            }
            if ((self::FIELD_TYPES[$name] ?? null) !== $type || isset($fields[$name])
                || $element->getBeforeElementHtml() || $element->getAfterElementHtml()
                || $element->getReadonly() || $element->getDisabled()
                || $element->getOnclick() || $element->getOnchange() || $element->getOnblur()
            ) {
                return null;
            }
            $value = $element instanceof DateField
                ? $element->getValueInstance()?->format('Y-m-d') ?? ''
                : $element->getValue();
            if (($value === null || $value === '') && $form->getFilterData()->getFrom() && $form->getFilterData()->getTo()
                && in_array($name, ['show_empty_rows', 'show_actual_columns'], true)
            ) {
                $value = '0';
            }
            $options = $type === 'date' ? [] : $this->options((array) ($element->getValues() ?? $element->getOptions()));
            if ($options === null || ($type === 'select' && !$options)) {
                return null;
            }
            $label = $element->getLabel() ?: match ($name) {
                'order_statuses' => __('Specified statuses'),
                'rules_list' => __('Specified cart price rules'),
                default => '',
            };
            $fields[$name] = [
                'type' => $type,
                'label' => (string) $label,
                'value' => $value,
                'options' => $options,
                'note' => (string) $element->getNote(),
                'required' => (bool) $element->getRequired(),
                'dependsOn' => self::DEPENDENCIES[$name] ?? null,
            ];
        }

        return isset($fields['from'], $fields['to'], $fields['period_type']) ? $fields : null;
    }

    public function scope(Switcher $switcher): array
    {
        $hasDefault = (bool) $switcher->hasDefaultOption();
        $options = $hasDefault ? ['' => (string) $switcher->getDefaultSelectionName()] : [];
        $storeParam = $switcher->getStoreVarName();
        if ($switcher->isShow()) {
            foreach ($switcher->getWebsites() as $website) {
                $groups = $switcher->getStoreGroups($website);
                foreach ($groups as $group) {
                    $stores = $switcher->getStores($group);
                    if (!$stores) {
                        continue;
                    }
                    if ($switcher->isWebsiteSwitchEnabled()) {
                        $options['website:' . $website->getId()] = (string) __('Website · %1', $website->getName());
                    }
                    if ($switcher->isStoreGroupSwitchEnabled()) {
                        $options['group:' . $group->getId()] = (string) __('Store · %1', $group->getName());
                    }
                    if ($switcher->isStoreSwitchEnabled()) {
                        foreach ($stores as $store) {
                            $options[$storeParam . ':' . $store->getId()] = (string) __('Store View · %1', $store->getName());
                        }
                    }
                }
            }
        }
        $value = match (true) {
            (bool) $switcher->getStoreId() => $storeParam . ':' . $switcher->getStoreId(),
            (bool) $switcher->getStoreGroupId() => 'group:' . $switcher->getStoreGroupId(),
            (bool) $switcher->getWebsiteId() => 'website:' . $switcher->getWebsiteId(),
            default => '',
        };

        return [
            'options' => $options,
            'value' => array_key_exists($value, $options) ? $value : '',
            'required' => !$hasDefault,
        ];
    }

    public function result(AbstractGrid $grid): ?array
    {
        try {
            return $this->buildResult($grid);
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    private function buildResult(AbstractGrid $grid): ?array
    {
        $this->prepare($grid);
        $columns = $grid->getColumns();
        $labels = $this->columnLabels($columns);
        if ($labels === null) {
            return null;
        }
        $rows = [];
        foreach ($grid->getCollection()->getItems() as $item) {
            $rows[] = $this->intervalRow($columns, $item, (string) $grid->getEmptyCellLabel());
            foreach ($grid->getMultipleRows($item) ?: [] as $child) {
                $rows[] = ['cells' => $this->row($columns, $child), 'subtotal' => false];
            }
            if ($grid->shouldRenderSubTotal($item)) {
                $subtotal = $grid->getSubTotalItem($item);
                if (!$subtotal instanceof DataObject) {
                    return null;
                }
                $rows[] = ['cells' => $this->row($columns, $subtotal, 'subtotals_label'), 'subtotal' => true];
            }
        }
        $totals = $grid->getTotals();

        return [
            'labels' => $labels,
            'rows' => $rows,
            'totals' => $totals instanceof DataObject && $totals->hasData()
                ? $this->row($columns, $totals, 'totals_label')
                : [],
            'exports' => $grid->getExportTypes() ?: [],
            'filtered' => (bool) ($grid->getFilterData()->getFrom() && $grid->getFilterData()->getTo()),
        ];
    }

    public function canRefresh(): bool
    {
        return $this->authorization->isAllowed('Magento_Reports::statistics_refresh');
    }

    public function periodColumns(PeriodGrid $grid): ?array
    {
        $columnSet = $grid->getColumnSet();
        $export = $grid->getChildBlock('grid.export');
        $collection = $grid->getCollection();
        if ($grid->getTemplate() !== 'Magento_Reports::grid.phtml' || !$grid->getDateFilterVisibility()
            || !$columnSet instanceof ColumnSet || !$export instanceof Export
            || !in_array($columnSet::class, [ColumnSet::class, ColumnSet::class . '\\Interceptor'], true)
            || !in_array($export::class, [Export::class, Export::class . '\\Interceptor'], true)
            || !$collection instanceof PeriodCollection
            || $columnSet->getRowUrl(new DataObject()) !== '#'
            || $grid->hasColumnRenderers() || $grid->hasColumnFilters()
        ) {
            return null;
        }

        return $this->columnLabels($columnSet->getColumns());
    }

    public function periodReport(PeriodGrid $grid, string $exportAction): ?array
    {
        try {
            return $this->buildPeriodReport($grid, $exportAction);
        } catch (\UnexpectedValueException) {
            return null;
        }
    }

    private function buildPeriodReport(PeriodGrid $grid, string $exportAction): ?array
    {
        $labels = $this->periodColumns($grid);
        if ($labels === null) {
            return null;
        }
        $stockExports = $grid->getChildBlock('grid.export')->getData('exportTypes');
        $routes = ['csv' => 'export' . $exportAction . 'Csv', 'excel' => 'export' . $exportAction . 'Excel'];
        if (!is_array($stockExports) || array_keys($stockExports) !== array_keys($routes)) {
            return null;
        }
        foreach ($routes as $format => $action) {
            if (($stockExports[$format]['urlPath'] ?? '') !== '*/*/' . $action || !isset($stockExports[$format]['label'])) {
                return null;
            }
        }

        $this->prepare($grid);
        $columnSet = $grid->getColumnSet();
        $this->prepare($columnSet);
        $columns = $columnSet->getColumns();
        $empty = array_fill_keys(array_keys($columns), '');
        $childColumns = $columnSet->getMultipleRowColumns();
        $from = $this->dateValue($grid, 'report_from');
        $to = $this->dateValue($grid, 'report_to');
        $selected = $from !== '' && $to !== '';
        $interval = $grid->getFilter('report_period') ?: 'day';
        $fields = [
            'from' => $this->periodField('date', __('From'), $from),
            'to' => $this->periodField('date', __('To'), $to),
            'period_type' => $this->periodField('select', __('Show By'), $interval, $grid->getPeriods()),
        ];
        $rows = [];
        foreach ($grid->getCollection() as $item) {
            if (!$columnSet->hasMultipleRows($item)) {
                $rows[] = $this->intervalRow($columns, $item, (string) $columnSet->getEmptyCellLabel());
                continue;
            }

            $columnSet->updateItemByFirstMultiRow($item);
            $rows[] = ['cells' => $this->row($columns, $item), 'subtotal' => false];
            $first = true;
            foreach ($columnSet->getMultipleRows($item) as $child) {
                if ($first) {
                    $first = false;
                    continue;
                }
                $cells = array_replace($empty, $this->row($childColumns, $child));
                $rows[] = ['cells' => $cells, 'subtotal' => false];
            }
            if ($columnSet->shouldRenderSubTotal($item)) {
                $rows[] = [
                    'cells' => $this->row($columns, $columnSet->getSubTotals($item), 'subtotals_label'),
                    'subtotal' => true,
                ];
            }
        }

        $totals = $columnSet->shouldRenderTotal() ? $columnSet->getTotals() : null;
        $exports = [];
        if ($selected && !$grid->getErrors()) {
            $query = array_filter(array_intersect_key($grid->getRequest()->getParams(), array_flip([
                'filter', 'website', 'group', 'store',
            ])), 'is_scalar');
            foreach ($routes as $format => $action) {
                $exports[] = new DataObject([
                    'label' => $stockExports[$format]['label'],
                    'url' => $grid->getUrl('*/*/' . $action, ['_query' => $query]),
                ]);
            }
        }

        return [$fields, [
            'labels' => $labels,
            'rows' => $rows,
            'totals' => $totals instanceof DataObject ? $this->row($columns, $totals, 'totals_label') : [],
            'exports' => $exports,
            'filtered' => $selected,
            'errors' => $grid->getErrors(),
        ]];
    }

    private function periodField(string $type, mixed $label, string $value, array $options = []): array
    {
        return compact('type', 'label', 'value', 'options') + ['note' => '', 'required' => true, 'dependsOn' => null];
    }

    private function dateValue(PeriodGrid $grid, string $field): string
    {
        $value = $grid->getFilter($field);
        if (!is_string($value) || $value === '') {
            return '';
        }
        $formatter = new \IntlDateFormatter($this->locale->getLocale(), \IntlDateFormatter::SHORT, \IntlDateFormatter::NONE, 'UTC');
        $formatter->setLenient(false);
        $timestamp = $formatter->parse($value);

        return $timestamp === false ? '' : gmdate('Y-m-d', $timestamp);
    }

    private function columnLabels(array $columns): ?array
    {
        $labels = [];
        foreach ($columns as $key => $column) {
            $renderer = $column->getRenderer();
            $class = str_ends_with($renderer::class, '\\Interceptor') ? get_parent_class($renderer) : $renderer::class;
            if (!$this->textRenderer($class) || $column->getFrameCallback() || $column->getEditable() || $column->getNl2br()
            ) {
                return null;
            }
            $labels[$key] = (string) $column->getHeader();
        }
        return $labels ?: null;
    }

    /**
     * A stock text renderer, or a module's subclass of one (such as a percentage), whose cells row() checks for markup.
     */
    private function textRenderer(string $class): bool
    {
        foreach (self::TEXT_RENDERERS as $stock) {
            if (is_a($class, $stock, true)) {
                return true;
            }
        }

        return false;
    }

    private function options(array $values): ?array
    {
        $options = [];
        foreach ($values as $key => $value) {
            $option = is_array($value) ? $value : ['value' => $key, 'label' => $value];
            if (!is_scalar($option['value'] ?? null) || !isset($option['label'])
                || array_diff_key($option, ['value' => true, 'label' => true, 'title' => true])
                || (isset($option['title']) && (string) $option['title'] !== (string) $option['label'])
            ) {
                return null;
            }
            $options[(string) $option['value']] = (string) $option['label'];
        }

        return $options;
    }

    private function row(array $columns, DataObject $item, ?string $summaryLabel = null): array
    {
        $values = [];
        foreach ($columns as $key => $column) {
            if ($summaryLabel !== null && ($label = $column->getData($summaryLabel))) {
                $values[$key] = (string) $label;
            } elseif (!$item->getIsEmpty() || $key === 'period') {
                $renderer = $column->getRenderer();
                $html = (string) $renderer->render($item);
                $class = str_ends_with($renderer::class, '\\Interceptor') ? get_parent_class($renderer) : $renderer::class;
                // A module's renderer subclass shows as text only while its cell is text; markup keeps the original report.
                if (!in_array($class, self::TEXT_RENDERERS, true) && $html !== strip_tags($html)) {
                    throw new \UnexpectedValueException('The report cell contains markup.');
                }
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the stock renderer’s entities for the text column.
                $values[$key] = html_entity_decode($html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            } else {
                $values[$key] = '';
            }
        }

        return $values;
    }

    private function intervalRow(array $columns, DataObject $item, string $emptyLabel): array
    {
        $cells = $this->row($columns, $item);
        if ($item->getIsEmpty() && count($cells) > 1 && $emptyLabel !== '') {
            return ['cells' => array_slice($cells, 0, 1, true), 'subtotal' => false, 'emptyLabel' => $emptyLabel];
        }
        return ['cells' => $cells, 'subtotal' => false];
    }

    private function prepare(Template $source): void
    {
        $template = $source->getTemplate();
        try {
            $source->setTemplate('')->toHtml();
        } finally {
            $source->setTemplate($template);
        }
    }
}
