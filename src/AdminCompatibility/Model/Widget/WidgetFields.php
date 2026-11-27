<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset\Element as StoreRenderer;
use Magento\CatalogWidget\Block\Product\ProductsList;
use Magento\CatalogWidget\Block\Product\Widget\Conditions;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Note;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Main;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Main\Layout;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Properties;
use Magento\Widget\Block\Adminhtml\Widget\Instance\Edit\Tab\Settings;
use Magento\Widget\Block\Adminhtml\Widget\Options;
use Magento\Widget\Model\Widget\Instance;

class WidgetFields
{
    public function __construct(
        private readonly LegacyFields $fields,
        private readonly EntityChoices $choices,
        private readonly WidgetConditions $conditions
    ) {
    }

    public function setup(Settings $settings): ?array
    {
        $settings->setTemplate('')->toHtml();
        $form = $settings->getForm();
        if (!$form->getElement('continue_button') instanceof Note) {
            return null;
        }
        $form->getElement('base_fieldset')->removeField('continue_button');

        $data = $this->fields->translate($form);
        if ($data === null || array_column($data['groups'][0]['fields'] ?? [], 'name') !== ['code', 'theme_id']) {
            return null;
        }

        return $data['groups'][0]['fields'];
    }

    public function editor(Main $main, Properties $properties, Instance $widget, ?string $proof = null): ?array
    {
        $main->setTemplate('')->toHtml();
        $form = $main->getForm();
        if ($proof !== null) {
            $form->addField(FormDraft::PROOF, 'hidden', ['name' => FormDraft::PROOF, 'value' => $proof]);
        }
        $layout = $form->getElement('layout_updates_fieldset')?->getRenderer();
        if (!$layout instanceof Layout || !in_array($layout::class, [Layout::class, Layout::class . '\\Interceptor'], true)
            || $layout->getTemplate() !== 'Magento_Widget::instance/edit/layout.phtml'
        ) {
            return null;
        }
        $form->getElements()->remove('layout_updates_fieldset');
        if ($stores = $form->getElement('store_ids')) {
            $renderer = $stores->getRenderer();
            if (!$renderer instanceof StoreRenderer
                || !in_array($renderer::class, [StoreRenderer::class, StoreRenderer::class . '\\Interceptor'], true)
                || $renderer->getTemplate() !== 'Magento_Backend::store/switcher/form/renderer/fieldset/element.phtml'
            ) {
                return null;
            }
            $stores->setRenderer($form->getElementRenderer());
        }
        $data = $this->fields->translate($form);
        $editable = array_diff_key($widget->getWidgetConfigAsArray()['parameters'] ?? [], ['template' => true]);
        if ($data === null || ($parameters = $this->parameters(
            $properties,
            $editable,
            $widget->getWidgetParameters(),
            $widget->getType()
        )) === null) {
            return null;
        }
        $data['hidden'] = [...$data['hidden'], ...$parameters['hidden']];
        if ($parameters['fields']) {
            $data['groups'][] = ['label' => $properties->getTabLabel(), 'fields' => $parameters['fields']];
        }

        return $data + ['placementBlock' => $layout];
    }

    public function insertion(Options $options, string $type, array $parameters, array $values = []): ?array
    {
        $options->setWidgetType($type)->setWidgetValues($values);
        return $this->parameters($options, $parameters, $values, $type);
    }

    private function parameters(Options $properties, array $editable, array $values, string $type): ?array
    {
        $entities = [];
        $tree = null;
        foreach ($editable as $key => $option) {
            $kind = $this->choices->kind($option);
            if ($kind !== null && empty($option['depends'])) {
                $entities[$key] = $kind;
            } elseif ($key === 'condition' && $type === ProductsList::class
                && ($option['type'] ?? null) === Conditions::class && !empty($option['visible'])
                && empty($option['depends']) && empty($option['helper_block'])
            ) {
                $tree = $this->conditions->prepare($values['conditions'] ?? null);
                if ($tree === null) {
                    return null;
                }
            } elseif (!empty($option['helper_block']) || !in_array($option['type'] ?? '', ['text', 'select', 'multiselect'], true)) {
                return null;
            }
        }

        $properties->setTemplate('')->toHtml();
        $fields = $hidden = $covered = $chooserNotes = [];
        foreach ($properties->getMainFieldset()->getElements() as $option) {
            if ($option instanceof Note && isset($chooserNotes[$option->getId()])) {
                unset($chooserNotes[$option->getId()]);
                continue;
            }
            $name = (string) $option->getName();
            if (!preg_match('/\Aparameters\[([a-zA-Z0-9_]+)\](?:\[\])?\z/', $name, $match)
                || !isset($editable[$match[1]]) || isset($covered[$match[1]]) || $option->getClass() !== 'widget-option'
            ) {
                return null;
            }
            $key = $match[1];
            $covered[$key] = true;
            if (isset($entities[$key])) {
                $chooserNotes['chooser' . $option->getId()] = true;
                $definition = $editable[$key];
                $value = $values ? ($values[$key] ?? '') : ($definition['value'] ?? '');
                $field = $this->entityField($option, $definition, $entities[$key], $value);
            } elseif ($key === 'condition' && $tree !== null) {
                $field = $this->conditions->field($option, $tree);
            } else {
                $option->setClass('');
                $option->setNote(preg_replace('~<br\s*/?>~i', "\n", (string) $option->getNote()));
                $field = $this->fields->field($option);
            }
            if ($field === null) {
                return null;
            }
            $depends = $this->dependencies((array) ($editable[$key]['depends'] ?? []), $editable);
            if ($depends === null) {
                return null;
            }
            $field['widgetDepends'] = $depends;
            if ($field['type'] === 'hidden') {
                if ($depends) {
                    return null;
                }
                $hidden[] = $field;
            } else {
                $fields[] = $field;
            }
        }
        $preserved = ['page_var_name' => true] + ($tree === null ? [] : ['conditions' => true]);
        if ($chooserNotes || array_diff_key($editable, $covered) || array_diff_key($values, $covered, $preserved)) {
            return null;
        }
        if (isset($values['page_var_name']) && !isset($covered['page_var_name'])) {
            if (!is_string($values['page_var_name'])) {
                return null;
            }
            $element = $properties->getMainFieldset()->addField('widget-page-var-name', 'hidden', ['name' => 'parameters[page_var_name]', 'value' => $values['page_var_name']]);
            $hidden[] = $this->fields->field($element);
        }

        return ['fields' => $fields, 'hidden' => $hidden];
    }

    private function entityField(AbstractElement $option, array $definition, string $kind, mixed $value): ?array
    {
        if ($option->getType() !== 'label' || !$option->getAfterElementHtml() || $option->getReadonly()
            || (!is_int($value) && !is_string($value))
        ) {
            return null;
        }
        $choice = $this->choices->prepare($kind, (string) $value);
        if ($choice === null) {
            return null;
        }

        return [
            'type' => 'widget_entity', 'id' => 'legacy-form-' . $option->getId(),
            'name' => (string) $option->getName(), 'label' => (string) $option->getLabel(),
            'notice' => (string) $option->getNote(), 'required' => (bool) $option->getRequired(),
            'disabled' => (bool) $option->getDisabled(),
            'openLabel' => __($definition['helper_block']['data']['button']['open']),
        ] + $choice;
    }

    private function dependencies(array $rules, array $parameters): ?array
    {
        $dependencies = [];
        foreach ($rules as $source => $rule) {
            if (!isset($parameters[$source]) || ($parameters[$source]['type'] ?? null) !== 'select'
                || !empty($parameters[$source]['depends']) || !is_array($rule)
            ) {
                return null;
            }
            $values = isset($rule['values']) && is_array($rule['values']) ? array_values($rule['values']) : [$rule['value'] ?? null];
            if (!$values || count(array_filter($values, 'is_scalar')) !== count($values)) {
                return null;
            }
            $dependencies['parameters[' . $source . ']'] = array_map('strval', $values);
        }

        return $dependencies;
    }
}
