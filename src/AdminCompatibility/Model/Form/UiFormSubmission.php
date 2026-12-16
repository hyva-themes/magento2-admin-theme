<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\View\Element\UiComponentInterface;

/**
 * The record a Magento UI form submits: its provider data with every field's starting value filled in.
 *
 * Magento's form posts its whole data source. Each field component writes its starting value into that source when it
 * initialises, so a field whose record has no value still posts one: its `default`, a caption-less select's first
 * option, a switch's "off" value, or an empty string. On a store view, every field with Magento's "Use Default Value"
 * box also sets `use_default[<field>]` to 1 while it inherits and to 0 while it holds its own value.
 *
 * A native page posts the fields it shows; ProviderRemainder posts the rest of this record, so the request is the one
 * Magento's page sends.
 */
class UiFormSubmission
{
    private const SERVICE = 'ui/form/element/helper/service';

    /**
     * Form elements whose starting value is a scalar the form posts as it is. A checkbox set without `multiple`
     * (radios) is one; with it, startingValue() gives its list.
     */
    private const SCALAR_ELEMENTS = [
        'input', 'textarea', 'select', 'multiselect', 'checkbox', 'date', 'wysiwyg', 'hidden', 'checkboxset',
    ];

    /**
     * Components whose children are templates (rows, listings, forms loaded later), not fields of the record.
     */
    private const TEMPLATES = ['dynamicRows', 'insertListing', 'insertForm', 'listing', 'actionDelete'];

    /**
     * The stock settings' "Use Config Settings" box, which writes the configured value into its field while checked.
     */
    private const USE_CONFIG = 'Magento_CatalogInventory/js/components/use-config-settings';

    /**
     * Inventory's product Quantity: it posts a quantity only when it differs from the starting one (0 on a new
     * product) and otherwise takes the quantity out of the form data.
     */
    private const CHANGED_ONLY = 'Magento_InventoryCatalogAdminUi/js/product/form/qty';

    /**
     * Data scopes the form takes out of its data before posting.
     *
     * @var string[]
     */
    private array $removed = [];

    /**
     * "Use Config Settings" boxes found while walking: [flag path, checked value, linked path, configured value].
     *
     * @var array<int,array{string,string,string,string}>
     */
    private array $linked = [];

    /**
     * The record with the starting value of every field the form declares, and the store-view inheritance flags.
     *
     * @param UiComponentInterface $form The prepared form component.
     * @param array $record The provider data the form reads, below its root scope ("data").
     * @return array{record: array, useDefault: array<string,string>}
     */
    public function record(UiComponentInterface $form, array $record): array
    {
        $useDefault = [];
        $this->linked = [];
        $this->removed = [];
        $root = $this->rootScope($form);
        // Magento's tabs layout (Magento\Ui\Component\Layout\Tabs) gives each section without a data scope of its
        // own "data.<section>", as the customer form's Account Information, and each component below it without one
        // its name; it leaves out a component configured invisible, so its field posts nothing of its own.
        $tabs = ($form->getData('layout/type') ?? null) === 'tabs';
        foreach ($form->getChildComponents() as $name => $child) {
            $config = (array) $child->getData('config');
            if ($tabs && !isset($config['formElement'])) {
                $own = (string) ($config['dataScope'] ?? '');
                $this->walk($child, $own !== '' ? $own : 'data.' . $name, $record, $useDefault, $tabs, true);
                continue;
            }
            $this->walk($child, $root, $record, $useDefault, $tabs);
        }
        // A checked "Use Config Settings" box of the stock settings writes the configured value into its field.
        foreach ($this->linked as [$flag, $checked, $path, $configured]) {
            if ((string) ($this->read($record, $flag) ?? '') === $checked) {
                $this->write($record, $path, $configured);
            }
        }
        foreach ($this->removed as $path) {
            $this->remove($record, $path);
        }

        return ['record' => $record, 'useDefault' => $useDefault];
    }

    /**
     * The starting value Magento's element gives a field from its configuration and the record's value.
     *
     * @param array $config The field component's configuration.
     * @param mixed $value The record's value (null when it has none).
     * @return mixed The value the form posts; null when the element posts nothing of its own.
     */
    public function startingValue(array $config, mixed $value): mixed
    {
        $element = (string) ($config['formElement'] ?? '');
        if ($element === 'checkboxset' && !in_array($config['multiple'] ?? false, [false, null, 0, '', 0.0], true)) {
            // Magento's checkbox set keeps a stored list, else takes its default list, its configured list or none:
            // any other stored value becomes an empty list, which the form posts as nothing.
            foreach ([$value, $config['default'] ?? null, $value ?? $config['value'] ?? null] as $candidate) {
                if (is_array($candidate)) {
                    return $candidate;
                }
            }
            return [];
        }
        if ($element === 'multiselect' && is_string($value)) {
            // Magento's multiselect reads a stored "12,13" as its list of options, and an empty value as none.
            return $value === '' ? [] : explode(',', $value);
        }
        if ($value !== null || !in_array($element, self::SCALAR_ELEMENTS, true)) {
            return $value;
        }
        if (array_key_exists('default', $config) && $config['default'] !== null) {
            $value = $config['default'];
        } elseif ($element === 'checkbox' && isset($config['valueMap']['false'])) {
            $value = $config['valueMap']['false'];
        } elseif ($element === 'select') {
            $value = SelectInitialValue::resolve('', $config, (array) ($config['options'] ?? []));
        }
        if (is_bool($value)) {
            return $element === 'checkbox' && isset($config['valueMap'][$value ? 'true' : 'false'])
                ? $config['valueMap'][$value ? 'true' : 'false']
                : ($value ? 'true' : 'false');
        }

        return $value ?? '';
    }

    /**
     * Fill the starting values of a component's fields and collect their "Use Default Value" flags.
     *
     * @param UiComponentInterface $component
     * @param string $scope The data scope the component's own scope is relative to.
     * @param array $record
     * @param array<string,string> $useDefault
     * @param bool $tabs Whether the form uses Magento's tabs layout.
     * @param bool $section Whether the component is a tabs section, whose scope is already resolved.
     * @return void
     */
    private function walk(
        UiComponentInterface $component,
        string $scope,
        array &$record,
        array &$useDefault,
        bool $tabs,
        bool $section = false
    ): void {
        $config = (array) $component->getData('config');
        if (!empty($config['componentDisabled'])
            || ($tabs && isset($config['visible']) && $config['visible'] == 0)
        ) {
            return;
        }
        if ($section) {
            foreach ($component->getChildComponents() as $child) {
                $this->walk($child, $scope, $record, $useDefault, $tabs);
            }
            return;
        }
        $own = (string) ($config['dataScope'] ?? ($tabs ? $component->getName() : ''));
        // A group declares the "container" element (the stock settings' value and "Use Config Settings" pairs).
        if (isset($config['formElement']) && $config['formElement'] !== 'container'
            && ($config['componentType'] ?? 'field') === 'field'
        ) {
            $path = $this->join($scope, $own !== '' ? $own : $component->getName());
            $this->fill($record, $path, $config);
            $this->collectLinked($path, $config);
            if (($config['component'] ?? null) === self::CHANGED_ONLY) {
                $this->removed[] = $path;
            }
            if (($config['service']['template'] ?? null) === self::SERVICE && empty($config['serviceDisabled'])) {
                $useDefault[$component->getName()] = empty($config['disabled']) ? '0' : '1';
            }
            return;
        }
        if (($config['componentType'] ?? '') === 'dynamicRows') {
            $this->fillRows($component, $this->join($scope, $own !== '' ? $own : $component->getName()), $record);
            return;
        }
        if (in_array($config['componentType'] ?? '', self::TEMPLATES, true)) {
            return;
        }
        $scope = $own !== '' ? $this->join($scope, $own) : $scope;
        foreach ($component->getChildComponents() as $child) {
            $this->walk($child, $scope, $record, $useDefault, $tabs);
        }
    }

    /**
     * Fill a field's starting value into the record at its data scope ("data.product.name").
     *
     * @param array $record
     * @param string $path
     * @param array $config
     * @return void
     */
    private function fill(array &$record, string $path, array $config): void
    {
        $value = $this->startingValue($config, $this->read($record, $path));
        if ($value !== null) {
            $this->write($record, $path, $value);
        }
    }

    /**
     * Dynamic rows whose record holds a plain value rather than rows, as the product's "Minimum Qty Allowed in
     * Shopping Cart" holding the configured minimum: Magento's rows read the value as a list of rows (one for each
     * character), each with its row number and its fields' starting values, and the form posts those rows.
     *
     * @param UiComponentInterface $rows
     * @param string $path
     * @param array $record
     * @return void
     */
    private function fillRows(UiComponentInterface $rows, string $path, array &$record): void
    {
        $value = $this->read($record, $path);
        $template = $rows->getComponent('record');
        if (!is_string($value) || $value === '' || $template === null) {
            return;
        }
        $identifier = (string) ($rows->getData('config/identificationProperty') ?? 'record_id');
        $fields = [];
        foreach ($template->getChildComponents() as $name => $field) {
            $config = (array) $field->getData('config');
            if (isset($config['formElement']) && empty($config['componentDisabled'])) {
                $fields[(string) ($config['dataScope'] ?? $name)] = $this->startingValue($config, null);
            }
        }
        $list = [];
        foreach (array_keys(mb_str_split($value)) as $index) {
            $list[] = [$identifier => (string) $index] + $fields;
        }
        $this->write($record, $path, $list);
    }

    /**
     * Note a "Use Config Settings" box and the field it writes to.
     *
     * @param string $path The box's data scope.
     * @param array $config
     * @return void
     */
    private function collectLinked(string $path, array $config): void
    {
        $link = (string) ($config['links']['linkedValue'] ?? '');
        $configured = $config['valueFromConfig'] ?? null;
        if (($config['component'] ?? null) === self::USE_CONFIG && is_scalar($configured)
            && isset($config['valueMap']['true'])
            && preg_match('/\A\$\{\s*\$\.provider\s*\}:(data\.[A-Za-z0-9_.]+)\z/', $link, $match)
        ) {
            $this->linked[] = [$path, (string) $config['valueMap']['true'], $match[1], (string) $configured];
        }
    }

    /**
     * The record's value at a data scope ("data.product.name"), or null.
     *
     * @param array $record
     * @param string $path
     * @return mixed
     */
    private function read(array $record, string $path): mixed
    {
        $keys = explode('.', $path);
        if (array_shift($keys) !== 'data') {
            return null;
        }
        foreach ($keys as $key) {
            if (!is_array($record) || !array_key_exists($key, $record)) {
                return null;
            }
            $record = $record[$key];
        }
        return $record;
    }

    /**
     * Take the value at a data scope out of the record.
     *
     * @param array $record
     * @param string $path
     * @return void
     */
    private function remove(array &$record, string $path): void
    {
        $keys = explode('.', $path);
        if (array_shift($keys) !== 'data' || !$keys) {
            return;
        }
        $node = &$record;
        $last = array_pop($keys);
        foreach ($keys as $key) {
            if (!isset($node[$key]) || !is_array($node[$key])) {
                return;
            }
            $node = &$node[$key];
        }
        unset($node[$last]);
    }

    /**
     * Set the value at a data scope below "data"; a scope outside it, or through a plain value, is left alone.
     *
     * @param array $record
     * @param string $path
     * @param mixed $value
     * @return void
     */
    private function write(array &$record, string $path, mixed $value): void
    {
        $keys = explode('.', $path);
        if (array_shift($keys) !== 'data' || !$keys) {
            return;
        }
        $node = &$record;
        $last = array_pop($keys);
        foreach ($keys as $key) {
            if (!isset($node[$key])) {
                $node[$key] = [];
            } elseif (!is_array($node[$key])) {
                return;
            }
            $node = &$node[$key];
        }
        $node[$last] = $value;
    }

    /**
     * The form's own data scope.
     *
     * Most forms declare "data"; a form without one (product_form) gives each section its own, and a component
     * outside "data" (a popup's working fields) is not posted.
     *
     * @param UiComponentInterface $form
     * @return string
     */
    private function rootScope(UiComponentInterface $form): string
    {
        return (string) ($form->getData('config/dataScope') ?? '');
    }

    /**
     * A child's data scope: absolute when it starts with "data", else below its parent's.
     *
     * @param string $scope
     * @param string $child
     * @return string
     */
    private function join(string $scope, string $child): string
    {
        if ($scope === '' || str_starts_with($child, 'data.') || $child === 'data') {
            return $child;
        }
        return $scope . '.' . $child;
    }
}
