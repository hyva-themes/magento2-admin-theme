<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Hyva\AdminCompatibility\Model\Config\RendererRegistry;
use Magento\CatalogInventory\Block\Adminhtml\Form\Field\Customergroup;
use Magento\Config\Block\System\Config\Form\Field\FieldArray\AbstractFieldArray;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\DataObject;

/**
 * Any Magento field array (`AbstractFieldArray` and its subclasses) as the shared rows control.
 *
 * The adapter reads what Magento's own `array.phtml` would read: the prepared columns, each column's cell template
 * from `renderCellTemplate()`, and the rows from `getArrayRows()`. A column is reproduced only when its cell is exactly
 * one text input or one single select posting `<element name>[<row id>][<column>]`, so the native form posts the same
 * names and values as Magento's. Any other cell (a checkbox, a hidden input, extra markup, a script, an unsupported
 * `validate-*` class) returns null, and the section keeps Magento's original form.
 */
class Rows implements FieldRendererInterface
{
    private const ROW = '__hyva_row__';

    /** Validators that read other fields of a whole form, which a cell does not have. */
    private const FORM_RULES = ['validate-per-page-value', 'validate-default-grid-size'];

    /** Attributes a cell control may carry; any other (disabled, readonly, maxlength, data-mage-init, on*) declines. */
    private const CONTROL_ATTRIBUTES = [
        'input' => ['type', 'id', 'name', 'value', 'class', 'size', 'style', 'title', 'data-ui-id'],
        'select' => ['id', 'name', 'class', 'style', 'title', 'data-ui-id'],
        'option' => ['value', 'selected'],
    ];

    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof AbstractFieldArray || $field['validation']) {
            return null;
        }

        $value = $field['value'];
        if ($value && !is_array($value)) {
            // Magento's template lists no rows for a value its backend did not decode, so its save would clear it.
            return null;
        }
        $element = clone $element;
        if (is_array($value)) {
            unset($value['__empty']);
            if (array_filter($value, static fn ($row): bool => !is_array($row))) {
                return null;
            }
            $element->setValue($value);
        }

        // Prepare the original columns without emitting the legacy field-array template.
        // A frontend model that throws here falls back to its own form instead of breaking the page.
        try {
            $renderer = clone $renderer;
            $renderer->setElement($element)->setTemplate('')->toHtml();
            $columns = $this->getColumns($renderer, (string) $element->getName());
            $rows = $columns ? $this->getRows($renderer, $columns) : null;
            if ($rows === null) {
                return null;
            }

            return array_replace($field, [
                'type' => 'rows',
                'controlBlock' => 'rows',
                'columns' => $columns,
                'rows' => $rows,
                'addLabel' => (string) $renderer->getAddButtonLabel(),
                'addAfter' => (bool) $renderer->isAddAfter(),
                // The rows are an ordered list: rows.phtml prints a grip per row (RendererRegistry::isSortable()).
                'sortable' => RendererRegistry::isSortable((array) $element->getFieldConfig()),
            ]);
        } catch (\Throwable) {
            return null;
        }
    }

    private function getColumns(AbstractFieldArray $renderer, string $name): array
    {
        $columns = [];
        foreach ($renderer->getColumns() as $column => $definition) {
            $column = (string) $column;
            if (!is_array($definition) || !preg_match('/\A[a-zA-Z0-9_-]+\z/', $column)) {
                return [];
            }
            $definition = $this->getColumn($renderer, $name, $column, $definition);
            if ($definition === null) {
                return [];
            }
            $columns[$column] = $definition;
        }

        return $columns;
    }

    /**
     * @param array $column Magento's column definition: label, size, style, class and renderer.
     */
    protected function getColumn(AbstractFieldArray $renderer, string $name, string $column, array $definition): ?array
    {
        try {
            // Renderers fill their names and lazily load their options while rendering the cell.
            $html = (string) $renderer->renderCellTemplate($column);
        } catch (\Throwable) {
            return null;
        }
        $cell = $this->parseCell($html, $name . '[' . self::ROW . '][' . $column . ']');
        if ($cell === null) {
            return null;
        }
        if ($cell['options'] !== null && ($definition['renderer'] ?? null) instanceof Customergroup) {
            foreach ($cell['options'] as &$option) {
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode the legacy value emitted by Magento.
                $option['label'] = stripslashes($option['label']);
            }
            unset($option);
        }

        return [
            'label' => (string) ($definition['label'] ?? $column),
            'options' => $cell['options'],
            'validation' => $cell['validation'],
        ];
    }

    /**
     * Read one cell template: one text input or one single select with the expected name, and nothing else.
     *
     * @return array{options: ?array, validation: string[]}|null
     */
    private function parseCell(string $html, string $expectedName): ?array
    {
        $html = str_replace('<%- _id %>', self::ROW, $html);
        // A select prepared for Magento's JS template marks the chosen option through option_extra_attrs.
        $html = (string) preg_replace('/<%=\s*option_extra_attrs\.option_\d+\s*%>/', '', $html);
        // The cell's own value placeholder; Magento sets the saved value after inserting the row.
        $html = (string) preg_replace('/<%-\s*[a-zA-Z0-9_]+\s*%>/', '', $html);
        if (str_contains($html, '<%') || trim($html) === '') {
            return null;
        }

        $document = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML(
            '<?xml encoding="UTF-8"><div>' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NONET
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $root = $loaded ? $document->getElementsByTagName('div')->item(0) : null;
        if (!$root instanceof \DOMElement) {
            return null;
        }

        $control = null;
        foreach ($root->childNodes as $node) {
            if ($node instanceof \DOMText && trim($node->textContent) === '') {
                continue;
            }
            if ($control !== null || !$node instanceof \DOMElement) {
                return null;
            }
            $control = $node;
        }
        if (!$control instanceof \DOMElement || !isset(self::CONTROL_ATTRIBUTES[$control->tagName])
            || $control->tagName === 'option' || !$this->hasOnlyAttributes($control)
            || $control->getAttribute('name') !== $expectedName
        ) {
            return null;
        }

        $validation = $this->getValidation($control->getAttribute('class'));
        if ($validation === null) {
            return null;
        }
        if ($control->tagName === 'input') {
            $type = strtolower($control->getAttribute('type') ?: 'text');
            return $type === 'text' && !$control->hasChildNodes()
                ? ['options' => null, 'validation' => $validation] : null;
        }

        $options = [];
        foreach ($control->childNodes as $node) {
            if ($node instanceof \DOMText && trim($node->textContent) === '') {
                continue;
            }
            // Option groups, scripts or other markup inside the select decline.
            if (!$node instanceof \DOMElement || $node->tagName !== 'option' || !$this->hasOnlyAttributes($node)
                || !$node->hasAttribute('value')
            ) {
                return null;
            }
            $options[] = ['value' => $node->getAttribute('value'), 'label' => trim($node->textContent)];
        }

        return $options ? ['options' => $options, 'validation' => $validation] : null;
    }

    private function hasOnlyAttributes(\DOMElement $element): bool
    {
        foreach ($element->attributes as $attribute) {
            if (!in_array(strtolower($attribute->nodeName), self::CONTROL_ATTRIBUTES[$element->tagName], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The cell's Magento validation classes as client rules; null when one is not supported.
     *
     * Classes the client validates become rules. Other `validate-*` and `required-*` classes are validators the editor
     * does not implement, so the field array keeps Magento's form. Any other class only styles or marks the cell
     * (`input-text`, `admin__control-select`, `customer_group_select`) and does not change what is posted.
     *
     * @return string[]|null
     */
    private function getValidation(string $class): ?array
    {
        $rules = [];
        foreach (preg_split('/\s+/', $class, -1, PREG_SPLIT_NO_EMPTY) as $token) {
            $rule = RendererRegistry::normaliseRule($token);
            if (in_array($rule, self::FORM_RULES, true)) {
                return null;
            }
            if (RendererRegistry::isSupportedRule($rule)) {
                $rules[] = $rule;
            } elseif (preg_match('/\A(?:validate|required)-/', $rule)) {
                return null;
            }
        }

        return array_values(array_unique($rules));
    }

    /**
     * The rows Magento's template would add, keyed by Magento's row id, with each column's value.
     *
     * @return array<string, array<string, string>>|null
     */
    private function getRows(AbstractFieldArray $renderer, array $columns): ?array
    {
        try {
            $prepared = $renderer->getArrayRows();
        } catch (\Throwable) {
            return null;
        }
        $rows = [];
        foreach ($prepared as $key => $row) {
            $key = (string) $key;
            if (!preg_match('/\A[a-zA-Z0-9_-]+\z/', $key) || !$row instanceof DataObject) {
                return null;
            }
            // Magento lists every saved key of the row as `<row id>_<key>`: a key without a column would be dropped.
            foreach (array_keys((array) $row->getData('column_values')) as $cell) {
                $cell = (string) $cell;
                if (!str_starts_with($cell, $key . '_') || !isset($columns[substr($cell, strlen($key) + 1)])) {
                    return null;
                }
            }
            $values = [];
            foreach (array_keys($columns) as $column) {
                $value = $row->getData($column);
                if ($value !== null && !is_scalar($value)) {
                    return null;
                }
                $values[$column] = (string) $value;
            }
            $rows[$key] = $values;
        }

        return $rows;
    }
}
