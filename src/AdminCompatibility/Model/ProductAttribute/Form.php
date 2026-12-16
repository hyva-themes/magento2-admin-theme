<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\ProductAttribute;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Backend\Block\Widget\Form\Generic;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Edit;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Edit\Tab;
use Magento\Catalog\Block\Adminhtml\Product\Helper\Form\Apply;
use Magento\Eav\Block\Adminhtml\Attribute\Edit\Options\Labels;
use Magento\Eav\Block\Adminhtml\Attribute\Edit\Options\Options;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form as DataForm;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Date;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Swatches\Block\Adminhtml\Attribute\Edit\Options\Text as TextSwatch;
use Magento\Swatches\Block\Adminhtml\Attribute\Edit\Options\Visual as VisualSwatch;
use Magento\Swatches\Controller\Adminhtml\Iframe\Show as SwatchUpload;
use Magento\Swatches\Helper\Media as SwatchMedia;

class Form
{
    private const SUPPORTED_INPUTS = [
        'text', 'textarea', 'texteditor', 'pagebuilder', 'date', 'datetime', 'boolean', 'select', 'multiselect',
        'price', 'media_image', 'gallery', 'weee',
    ];

    private const SWATCH_OPTIONS = [
        'swatch_text' => ['main.swatches_text', TextSwatch::class, 'Magento_Swatches::catalog/product/attribute/text.phtml'],
        'swatch_visual' => ['main.swatches_visual', VisualSwatch::class, 'Magento_Swatches::catalog/product/attribute/visual.phtml'],
    ];

    public function __construct(
        private readonly LegacyFields $fields,
        private readonly AuthorizationInterface $authorization,
        private readonly ObjectManagerInterface $objects
    ) {
    }

    public function prepare(LayoutInterface $layout, ?string $expectedSwatchInput = null): ?array
    {
        $options = $layout->getBlock('main.advanced');
        $labels = $layout->getBlock('attribute_edit_tabs.labels');
        if (!StockClass::is($layout->getBlock('attribute_edit_content'), Edit::class)
            || !StockClass::is($options, Options::class) || !StockClass::is($labels, Labels::class)
            || array_diff($layout->getChildNames('content'), ['attribute_edit_content'])
            || array_diff($layout->getChildNames('attribute_edit_tabs'), ['main', 'attribute_edit_tabs.labels', 'attribute_edit_tabs.front'])
            || array_diff($layout->getChildNames('main'), ['main.base', 'main.advanced', 'main.options', 'main.swatches_visual', 'main.swatches_text'])
        ) {
            return null;
        }

        $optionBlocks = ['select' => $options];
        $inputs = self::SUPPORTED_INPUTS;
        foreach (self::SWATCH_OPTIONS as $mode => [$name, $class, $template]) {
            $block = $layout->getBlock($name);
            if (!$block) {
                continue;
            }
            if (!StockClass::is($block, $class) || $block->getTemplate() !== $template || $layout->getChildNames($name)) {
                return null;
            }
            $optionBlocks[$mode] = $block;
            $inputs[] = $mode;
        }

        $groups = $hidden = $names = $typeHidden = [];
        foreach ([
            'main.base' => Tab\Main::class,
            'main.options' => Tab\Advanced::class,
            'attribute_edit_tabs.front' => Tab\Front::class,
        ] as $name => $class) {
            $block = $layout->getBlock($name);
            if (!$block instanceof Generic || !StockClass::is($block, $class)) {
                return null;
            }
            $block->setTemplate('')->toHtml();
            $form = $block->getForm();
            if (!$form instanceof DataForm || !$this->translate($form, $groups, $hidden, $names, $inputs)) {
                return null;
            }
            if ($name === 'main.base') {
                $input = $form->getElement('frontend_input');
                if (!$input
                    || ($expectedSwatchInput !== null && $input->getValue() !== $expectedSwatchInput)
                    || !$this->addOptions($groups, $optionBlocks, $input)
                ) {
                    return null;
                }
                foreach ((array) $input->getValues() as $option) {
                    if (in_array($option['value'], $inputs, true) && !empty($option['hide_fields'])) {
                        $typeHidden[$option['value']] = array_values((array) $option['hide_fields']);
                    }
                }
            }
        }
        $storeLabels = $this->storeLabels($labels);
        if ($storeLabels) {
            $groups[] = ['label' => (string) __('Store View Labels'), 'fields' => $storeLabels];
        }

        $this->initialVisibility($groups, $typeHidden);

        return ['groups' => $groups, 'hidden' => $hidden, 'typeHidden' => $typeHidden];
    }

    /**
     * Hide the fields, option lists and storefront fieldset that product-attribute-form.js hides for the current
     * input type, so the form prints in the shape the script keeps (its synchronize() rules). Only visibility is
     * printed: the script still sets which fields are disabled.
     */
    private function initialVisibility(array &$groups, array $typeHidden): void
    {
        $values = [];
        foreach ($groups as $group) {
            foreach ($group['fields'] as $field) {
                if (isset($field['name'])) {
                    $values[(string) $field['name']] = $field['value'] ?? null;
                }
            }
        }
        $current = (string) ($values['frontend_input'] ?? '') ?: 'text';
        $swatch = in_array($current, ['swatch_text', 'swatch_visual'], true);
        $hidden = $swatch ? [] : ($typeHidden[$current] ?? []);
        $searchable = (string) ($values['is_searchable'] ?? '') === '1';
        $hasDefault = !in_array('_default_value', $hidden, true);
        $visible = [
            'default_value_text' => $hasDefault && in_array($current, ['text', 'price', 'texteditor'], true),
            'default_value_yesno' => $hasDefault && $current === 'boolean',
            'default_value_date' => $hasDefault && $current === 'date',
            'default_value_datetime' => $hasDefault && $current === 'datetime',
            'default_value_textarea' => $hasDefault && $current === 'textarea',
            'is_required' => $current !== 'media_image',
            'is_unique' => $current !== 'media_image',
            'is_global' => $current !== 'price' && !in_array('_scope', $hidden, true),
            'frontend_class' => $current !== 'media_image' && !in_array('frontend_class', $hidden, true),
            'is_html_allowed_on_front' => in_array($current, ['text', 'textarea', 'select', 'multiselect'], true),
            'is_wysiwyg_enabled' => $current === 'textarea',
            'update_product_preview_image' => $swatch,
            'use_product_image_for_swatch' => $current === 'swatch_visual',
            'is_filterable_in_search' => $searchable,
            'is_visible_in_advanced_search' => $searchable,
        ];
        foreach ($hidden as $name) {
            if (!str_starts_with((string) $name, '_') && $name !== 'frontend_class') {
                $visible[(string) $name] = false;
            }
        }
        $active = $current === 'multiselect' ? 'select' : $current;
        foreach ($groups as &$group) {
            foreach ($group['fields'] as &$field) {
                if ($field['type'] === 'attribute_options') {
                    $field['active'] = $field['mode'] === $active;
                    continue;
                }
                $name = (string) ($field['name'] ?? '');
                if (isset($field['apply'])) {
                    $field['hidden'] = empty($field['value']);
                } elseif (isset($visible[$name]) && !$visible[$name]) {
                    $field['hidden'] = true;
                }
                if ($name === 'is_searchable') {
                    $group['hidden'] = $current === 'media_image' || in_array('_front_fieldset', $hidden, true);
                }
            }
            unset($field);
        }
        unset($group);
    }

    /**
     * The option list and store view labels of another attribute editor that uses Magento's attribute option blocks
     * (customer and RMA item attributes), as this editor shows them; null when the blocks are not in that shape.
     *
     * @return array{options: array, labels: array<int, array>}|null
     */
    public function optionFields(mixed $options, mixed $labels, string $type): ?array
    {
        if (!StockClass::is($options, Options::class) || !StockClass::is($labels, Labels::class)) {
            return null;
        }
        $groups = [['label' => '', 'fields' => []]];
        return $this->addOptionPanel($groups, $options, 'select', $type)
            ? ['options' => $groups[0]['fields'][0], 'labels' => $this->storeLabels($labels)] : null;
    }

    private function translate(DataForm $form, array &$groups, array &$hidden, array &$names, array $inputs): bool
    {
        foreach ($form->getElements() as $fieldset) {
            if (!$fieldset instanceof Fieldset || $fieldset->getBeforeElementHtml() || $fieldset->getAfterElementHtml()) {
                return false;
            }
            $fields = [];
            foreach ($fieldset->getElements() as $element) {
                $field = $this->field($element, $inputs);
                if ($field === null || isset($names[$field['name']])) {
                    return false;
                }
                $names[$field['name']] = true;
                if ($field['type'] === 'hidden') {
                    $hidden[] = $field;
                } else {
                    $fields[] = $field;
                }
            }
            if ($fields) {
                $groups[] = ['label' => (string) ($fieldset->getLegend() ?: __('Properties')), 'fields' => $fields];
            }
        }
        return true;
    }

    private function field(AbstractElement $element, array $inputs): ?array
    {
        $element = clone $element;
        $name = (string) $element->getName();
        $plainLabel = $element->getId() === 'attribute_label';
        if ($plainLabel) {
            $element->removeClass('validate-no-html-tags');
        }
        if ($element->getReadonly() && $element->getDisabled()) {
            $element->setData('readonly', false);
        }
        if ($element instanceof Apply) {
            $element->setDisabled($element->getDisabled() || $element->getReadonly());
            $element->setData('readonly', false);
        }
        $date = $element instanceof Date && in_array($name, ['default_value_date', 'default_value_datetime'], true);
        if ($date) {
            $format = trim($element->getDateFormat() . ' ' . $element->getTimeFormat());
            $element->setType('text');
        }
        if ($name === 'is_filterable') {
            $element->setNote(preg_replace('/\s+/', ' ', strip_tags((string) $element->getNote())));
        }
        if ($name === 'frontend_input') {
            $values = array_filter(
                (array) $element->getValues(),
                static fn (array $option): bool => in_array($option['value'], $inputs, true)
            );
            $element->setValues(array_map(
                static fn (array $option): array => array_intersect_key($option, ['value' => true, 'label' => true, 'disabled' => true]),
                array_values($values)
            ));
        }
        $field = $this->fields->field($element);
        if ($field === null) {
            return null;
        }
        if ($plainLabel) {
            $field['plainLabel'] = true;
        }
        if ($date) {
            $field['notice'] = trim($field['notice'] . ' ' . __('Format %1', $format));
        }
        if ($element instanceof Apply) {
            $field['apply'] = [
                'all' => (string) $element->getModeLabels('all'),
                'custom' => (string) $element->getModeLabels('custom'),
            ];
        }
        if ($name === 'frontend_input') {
            $selected = $field['value'] ?: 'text';
            if (!in_array($selected, $inputs, true)) {
                return null;
            }
            $field['value'] = $selected;
        }
        return $field;
    }

    private function addOptions(array &$groups, array $blocks, AbstractElement $input): bool
    {
        $type = (string) ($input->getValue() ?: 'text');
        $available = array_column((array) $input->getValues(), 'value');
        foreach ($blocks as $mode => $block) {
            if (!in_array($mode, $available, true)
                || ($input->getDisabled() && $mode !== ($type === 'multiselect' ? 'select' : $type))
            ) {
                continue;
            }
            if (!$this->addOptionPanel($groups, $block, $mode, $type)) {
                return false;
            }
        }
        return true;
    }

    private function addOptionPanel(array &$groups, Options $block, string $mode, string $type): bool
    {
        $stores = [];
        foreach ($block->getStoresSortedBySortOrder() as $store) {
            $stores[(int) $store->getId()] = (string) $store->getName();
        }
        if (!isset($stores[0])) {
            return false;
        }

        $rows = [];
        $active = $mode === ($type === 'multiselect' ? 'select' : $type);
        $defaultOnly = $active && $block->canManageOptionDefaultOnly();
        if ($active) {
            foreach ($block->getOptionValues() as $value) {
                $id = (string) $value->getData('id');
                if ($id === '' && $defaultOnly) {
                    continue;
                }
                if (!ctype_digit($id)) {
                    return false;
                }
                $row = [
                    'key' => $id,
                    'selected' => (bool) $value->getData('checked'),
                    'order' => (int) $value->getData('sort_order'),
                    'values' => [],
                ];
                foreach (array_keys($stores) as $storeId) {
                    $label = (string) $value->getData('store' . $storeId);
                    $row['values'][$storeId] = $mode === 'select' ? htmlspecialchars_decode($label, ENT_QUOTES) : $label;
                    if ($mode === 'swatch_text') {
                        $row['swatches'][$storeId] = (string) $value->getData('swatch' . $storeId);
                    }
                }
                if ($mode === 'swatch_visual') {
                    $row['visual'] = (string) $value->getData('defaultswatch0');
                }
                $rows[] = $row;
            }
        }
        $groups[array_key_last($groups)]['fields'][] = [
            'type' => 'attribute_options',
            'mode' => $mode,
            'stores' => $stores,
            'rows' => $rows,
            'multiple' => $type === 'multiselect',
            'defaultOnly' => $defaultOnly,
            'readOnly' => (bool) $block->getReadOnly(),
            'mediaUrl' => $mode === 'swatch_visual' ? $this->objects->get(SwatchMedia::class)->getSwatchMediaUrl() : '',
            'uploadUrl' => $mode === 'swatch_visual' && $this->authorization->isAllowed(SwatchUpload::ADMIN_RESOURCE)
                ? $block->getUrl('swatches/iframe/show') : '',
        ];
        return true;
    }

    private function storeLabels(Labels $block): array
    {
        $values = $block->getLabelValues();
        $fields = [];
        foreach ($block->getStores() as $store) {
            $id = (int) $store->getId();
            if ($id !== 0) {
                $fields[] = [
                    'id' => 'product-attribute-label-' . $id,
                    'name' => "frontend_label[$id]",
                    'scope' => "frontend_label[$id]",
                    'scopeLabel' => '',
                    'label' => (string) $store->getName(),
                    'notice' => '',
                    'type' => 'text',
                    'value' => (string) ($values[$id] ?? ''),
                    'required' => false,
                    'disabled' => false,
                    'validation' => [],
                    'omitUntouched' => false,
                    'plainLabel' => true,
                ];
            }
        }
        return $fields;
    }
}
