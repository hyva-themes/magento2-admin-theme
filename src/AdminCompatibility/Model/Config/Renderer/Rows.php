<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\CatalogInventory\Block\Adminhtml\Form\Field\Customergroup;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\View\Element\Html\Select;

class Rows implements FieldRendererInterface
{
    private const COLUMN_CLASSES = [
        'required-entry', 'validate-number', 'validate-zero-or-greater', 'validate-greater-than-zero', 'admin__control-text',
    ];

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof AbstractFieldArray || $field['validation']) {
            return null;
        }

        // Prepare the original columns without emitting the legacy field-array template.
        $renderer = clone $renderer;
        $renderer->setElement(clone $element)->setTemplate('')->toHtml();
        $columns = $this->getColumns($renderer);
        $value = $field['value'];
        if (!$columns || ($value && !is_array($value))) {
            return null;
        }

        $rows = is_array($value) ? $value : [];
        unset($rows['__empty']);
        foreach ($rows as $key => $row) {
            if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', (string) $key)
                || !is_array($row) || array_diff_key($row, $columns)
                || array_filter($row, static fn ($value): bool => $value !== null && !is_scalar($value))
            ) {
                return null;
            }
        }

        return array_replace($field, [
            'type' => 'rows',
            'controlBlock' => 'rows',
            'columns' => $columns,
            'rows' => $rows,
            'addLabel' => $renderer->getAddButtonLabel(),
            'addAfter' => $renderer->isAddAfter(),
        ]);
    }

    private function getColumns(AbstractFieldArray $renderer): array
    {
        $columns = [];
        foreach ($renderer->getColumns() as $name => $column) {
            $definition = $this->getColumn($renderer, $name, $column);
            if ($definition === null) {
                return [];
            }
            $columns[$name] = $definition;
        }

        return $columns;
    }

    protected function getColumn(AbstractFieldArray $renderer, string $name, array $column): ?array
    {
        $class = trim((string) ($column['class'] ?? ''));
        $classes = preg_split('/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY);
        $select = $column['renderer'] ?? null;
        if (array_diff($classes, self::COLUMN_CLASSES) || ($select && !$select instanceof Select)) {
            return null;
        }

        $options = null;
        if ($select) {
            // Select renderers can lazily load their option sources during preparation.
            $renderer->renderCellTemplate($name);
            $options = $select->getOptions();
            if (!$options || array_filter($options, static fn ($option): bool => !is_array($option)
                || !is_scalar($option['value'] ?? null) || !isset($option['label']) || !empty($option['params']))) {
                return null;
            }
            if ($select instanceof Customergroup) {
                foreach ($options as &$option) {
                    if (is_string($option['label'])) {
                        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the legacy value emitted by Magento.
                        $option['label'] = stripslashes($option['label']);
                    }
                }
                unset($option);
            }
        }

        return [
            'label' => $column['label'],
            'options' => $options,
            'validation' => array_values(array_diff($classes, ['admin__control-text'])),
        ];
    }
}
