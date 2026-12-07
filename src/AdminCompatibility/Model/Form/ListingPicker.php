<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Product\CollectionTranslator;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;

/**
 * Translates Magento's stock "choose products in a modal listing, show them as rows" fieldset without any
 * registration: a button, a modal with one insertListing and one dynamicRows grid fed by that listing.
 * A control that is not stock blocks the translation until a module describes it under Compatibility "controls".
 */
class ListingPicker
{
    public const HANDLE = 'hyva_admin_form_listing_picker';
    private const TEMPLATE = 'Hyva_AdminCompatibility::product/collection.phtml';
    private const ROWS = 'Magento_Ui/js/dynamic-rows/dynamic-rows-grid';
    private const LISTING = 'Magento_Ui/js/form/components/insert-listing';
    private const CELLS = [
        '', 'Magento_Ui/js/form/element/abstract', 'Magento_Ui/js/form/element/text',
        'Magento_Ui/js/dynamic-rows/action-delete', 'Magento_Ui/js/dynamic-rows/record',
    ];
    private const BUTTONS = ['', 'Magento_Ui/js/form/components/button', 'Magento_Ui/js/form/components/group', 'uiComponent'];
    private const OPTIONS = ['linkAttributes', 'empty', 'description'];

    public function __construct(
        private readonly Compatibility $compatibility,
        private readonly CollectionTranslator $collections,
        private readonly CollectionFactory $products
    ) {
    }

    public function matches(UiComponentInterface $fieldset): bool
    {
        $types = [];
        foreach ($fieldset->getChildComponents() as $child) {
            $types[$this->type($child)] = true;
        }
        return isset($types['dynamicRows'], $types['modal']);
    }

    /**
     * @param UiComponentInterface|null $blocked the control that keeps the form on Magento, for the fallback report
     */
    public function translate(UiComponentInterface $fieldset, ?array $record, ?UiComponentInterface &$blocked = null): ?NativeSection
    {
        $rows = $listing = null;
        $label = $description = $submit = '';
        foreach ($fieldset->getChildComponents() as $child) {
            $config = $this->config($child);
            $type = $this->type($child);
            if ($this->declared($child)['ignore']) {
                continue;
            }
            if ($type === 'dynamicRows' && $rows === null) {
                $rows = $child;
            } elseif ($type === 'modal' && $listing === null && count($child->getChildComponents()) === 1) {
                $listing = current($child->getChildComponents());
                foreach ((array) ($config['options']['buttons'] ?? []) as $button) {
                    if (is_array($button) && str_contains((string) ($button['class'] ?? ''), 'action-primary')) {
                        $submit = (string) ($button['text'] ?? '');
                    }
                }
            } elseif ($type === 'container' && $this->isButtonSet($child, $label, $blocked)) {
                $description = (string) ($config['content'] ?? $description);
            } else {
                $blocked ??= $child;
                return null;
            }
        }
        if ($rows === null || $listing === null || !$this->supportsControls($rows, $listing, $blocked)) {
            $blocked ??= $rows ?? $fieldset;
            return null;
        }

        $config = $this->config($rows);
        $picker = $this->config($listing);
        $scope = (string) ($config['dataScope'] ?? '');
        $name = (string) $rows->getName();
        $map = (array) ($config['map'] ?? []);
        $namespace = (string) ($picker['ns'] ?? '');
        $url = $picker['update_url'] ?? $picker['render_url'] ?? null;
        // The native picker lists products: it reads entity_id, name and sku from the listing's rows.
        if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $scope) || !preg_match('/\A[a-z][a-z0-9_]*\z/', $name)
            || !preg_match('/\A[a-z][a-zA-Z0-9_]*\z/', $namespace) || !is_string($url) || $url === ''
            || ($config['dataProvider'] ?? null) !== 'data.' . $namespace
            || ($map['id'] ?? null) !== 'entity_id' || !isset($map['name'])
            || !empty($config['addButton']) || !empty($config['renderDefaultRecord'])
        ) {
            $blocked = $rows;
            return null;
        }
        if ($record === null) {
            return new NativeSection(self::TEMPLATE, [], [$scope], null, [self::HANDLE]);
        }

        $stored = $record[$scope] ?? [];
        if (!is_array($stored) || array_diff(array_keys($stored), [$name])) {
            $blocked = $rows;
            return null;
        }
        $items = $this->named((array) ($stored[$name] ?? []));
        $collection = $this->collections->collection($rows, $items, $scope . '[' . $name . ']');
        $collection['summary'] = array_values(array_filter($collection['fields'], static fn (array $field): bool =>
            !in_array($field['path'], ['id', 'name', 'sku', 'thumbnail'], true)));
        $collection['fields'] = [];
        $collection['description'] = $description;
        $collection['empty'] = (string) __('No products selected.');
        $collection['linkRows'] = true;
        $collection['readonly'] = false;
        $collection['post'] = true;
        $collection['orderKey'] = null;
        $collection['reorder'] = false;
        $collection['delete'] = null;
        if (!empty($config['reachabilityUrl'])) {
            $collection['reachability'] = [
                'inputs' => array_intersect_key(
                    (array) ($config['reachabilityInputs'] ?? []),
                    array_fill_keys(array_column($items, 'id'), true)
                ),
                'url' => (string) $config['reachabilityUrl'],
            ];
        }
        $collection['picker'] = [
            'url' => $url,
            'namespace' => $namespace,
            'label' => $label !== '' ? $label : (string) __('Add Products'),
            'submitLabel' => $submit !== '' ? $submit : (string) __('Add Selected Products'),
            'product' => 0,
            'store' => 0,
            'params' => $this->params($picker, $record),
            'map' => $map,
        ];
        $options = array_intersect_key($this->declared($rows)['options'], array_fill_keys(self::OPTIONS, true));
        $collection = array_filter($options, 'is_string') + $collection;

        return new NativeSection(
            self::TEMPLATE,
            ['id' => $fieldset->getName()] + $this->collections->section([$collection], [], [], []),
            [$scope],
            null,
            [self::HANDLE]
        );
    }

    /**
     * Magento passes form values to the listing with an import ("from the form's data") and an export
     * ("into the listing's request parameters") under the same key. The native picker sends the same parameters.
     */
    private function params(array $picker, array $record): array
    {
        $params = [];
        foreach ((array) ($picker['params'] ?? []) as $name => $value) {
            if (is_scalar($value) && preg_match('/\A[a-zA-Z][\w]*\z/', (string) $name)) {
                $params[$name] = ['name' => $name, 'value' => (string) $value];
            }
        }
        foreach ((array) ($picker['exports'] ?? []) as $key => $target) {
            $source = $picker['imports'][$key] ?? null;
            if (!is_string($target) || !is_string($source)
                || !preg_match('/\A\$\{ \$\.externalProvider \}:params\.([a-zA-Z]\w*)\z/', $target, $to)
                || !preg_match('/\A\$\{ \$\.provider \}:data\.([a-zA-Z]\w*)\z/', $source, $from)
            ) {
                continue;
            }
            $value = $record[$from[1]] ?? '';
            $params[$to[1]] = [
                'name' => $to[1],
                'field' => $from[1],
                'value' => is_array($value) ? implode(',', array_filter($value, 'is_scalar')) : (is_scalar($value) ? (string) $value : ''),
            ];
        }
        return array_values($params);
    }

    private function supportsControls(UiComponentInterface $rows, UiComponentInterface $listing, ?UiComponentInterface &$blocked): bool
    {
        if ($this->resolve($rows) !== self::ROWS) {
            $blocked = $rows;
            return false;
        }
        if ($this->resolve($listing) !== self::LISTING || $this->type($listing) !== 'insertListing') {
            $blocked = $listing;
            return false;
        }
        $pending = array_values($rows->getChildComponents());
        while ($cell = array_shift($pending)) {
            $config = $this->config($cell);
            $template = (string) ($config['elementTmpl'] ?? '');
            $declared = $this->declared($cell);
            // Cells are shown, not edited: an input cell would need its value posted with the row.
            if (!in_array($this->resolve($cell), self::CELLS, true)
                || ($template !== '' && !str_starts_with($template, 'ui/dynamic-rows/cells/') && $declared['as'] === null)
            ) {
                $blocked = $cell;
                return false;
            }
            array_push($pending, ...array_values($cell->getChildComponents()));
        }
        return true;
    }

    private function isButtonSet(UiComponentInterface $container, string &$label, ?UiComponentInterface &$blocked): bool
    {
        $pending = [$container];
        while ($node = array_shift($pending)) {
            if (!in_array($this->resolve($node), self::BUTTONS, true)) {
                $blocked ??= $node;
                return false;
            }
            $config = $this->config($node);
            if ($this->resolve($node) === 'Magento_Ui/js/form/components/button') {
                $label = (string) ($config['title'] ?? $label);
            }
            array_push($pending, ...array_values($node->getChildComponents()));
        }
        return true;
    }

    /** Rows that return after a refused save only carry their ids. */
    private function named(array $rows): array
    {
        $rows = array_values(array_filter($rows, static fn ($row): bool =>
            is_array($row) && is_scalar($row['id'] ?? null) && ctype_digit((string) $row['id']) && (int) $row['id'] > 0));
        $ids = [];
        foreach ($rows as $row) {
            if (!isset($row['name'])) {
                $ids[] = (int) $row['id'];
            }
        }
        if (!$ids) {
            return $rows;
        }
        $products = $this->products->create()->addAttributeToSelect('name')->addIdFilter($ids);
        foreach ($rows as &$row) {
            $product = isset($row['name']) ? null : $products->getItemById((int) $row['id']);
            if ($product) {
                $row += ['name' => $product->getName(), 'sku' => $product->getSku()];
            }
        }
        unset($row);
        return $rows;
    }

    private function type(UiComponentInterface $component): string
    {
        // A field only knows its component name once Magento has prepared it.
        return (string) ($this->config($component)['componentType']
            ?? ($component instanceof Field ? 'field' : $component->getComponentName()));
    }

    private function resolve(UiComponentInterface $component): string
    {
        return $this->declared($component)['as'] ?? $this->javascript($component);
    }

    private function declared(UiComponentInterface $component): array
    {
        return $this->compatibility->control($this->javascript($component));
    }

    private function javascript(UiComponentInterface $component): string
    {
        $javascript = $this->config($component)['component'] ?? $component->getData('js_config/component') ?? '';
        return is_string($javascript) ? $javascript : '';
    }

    private function config(UiComponentInterface $component): array
    {
        return (array) $component->getData('config');
    }
}
