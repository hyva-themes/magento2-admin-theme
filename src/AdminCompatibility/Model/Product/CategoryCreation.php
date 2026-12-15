<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Controller\Adminhtml\Category\Save;
use Magento\Catalog\Ui\DataProvider\Product\Form\NewCategoryDataProvider;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Form\Field;

class CategoryCreation
{
    public const FORM_NAMESPACE = 'new_category_form';

    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function canOpen(UiComponentInterface $form): ?bool
    {
        if (!$this->authorization->isAllowed(Save::ADMIN_RESOURCE)) {
            return false;
        }
        $children = $form->getChildComponents();
        $details = $children['product-details'] ?? null;
        $category = $details?->getChildComponents()['container_category_ids'] ?? null;
        $button = $category?->getChildComponents()['create_category_button'] ?? null;
        if (!$button || $button->getData('config/disabled') || $button->getData('config/componentDisabled')
            || $button->getData('config/visible') === false
        ) {
            return false;
        }
        $modal = $children['create_category_modal'] ?? null;
        $insert = $modal?->getChildComponents()['create_category'] ?? null;
        $config = $insert?->getConfiguration() ?? [];
        if (($button->getData('config/component') ?? '') !== 'Magento_Ui/js/form/components/button'
            || ($config['component'] ?? '') !== 'Magento_Ui/js/form/components/insert-form'
            || ($config['ns'] ?? '') !== self::FORM_NAMESPACE || ($config['formSubmitType'] ?? '') !== 'ajax'
            || array_keys($modal->getChildComponents()) !== ['create_category']
        ) {
            return null;
        }
        return true;
    }

    public function prepare(UiComponentInterface $form): ?array
    {
        $provider = $form->getContext()->getDataProvider();
        $config = $provider?->getConfigData() ?? [];
        $children = $form->getChildComponents();
        $fields = ($children['data'] ?? null)?->getChildComponents() ?? [];
        $name = ($fields['name'] ?? null)?->getConfiguration() ?? [];
        $parent = ($fields['parent'] ?? null)?->getConfiguration() ?? [];
        $save = $config['submit_url'] ?? '';
        if (!$provider instanceof NewCategoryDataProvider || array_diff(array_keys($children), [self::FORM_NAMESPACE . '_data_source', 'data'])
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Use PHP path parsing for Magento-configured URLs.
            || !is_string($save) || !str_contains((string) parse_url($save, PHP_URL_PATH), '/catalog/category/save/')
            || !empty($config['validate_url'])
            || !($fields['name'] ?? null) instanceof Field || !($fields['parent'] ?? null) instanceof Field
            || ($name['component'] ?? '') !== 'Magento_Ui/js/form/element/abstract' || ($name['dataScope'] ?? '') !== 'data.name'
            || ($name['formElement'] ?? '') !== 'input' || !empty($name['listens'])
            || ($parent['component'] ?? '') !== 'Magento_Catalog/js/components/new-category' || ($parent['dataScope'] ?? '') !== 'data.parent'
            || ($parent['formElement'] ?? '') !== 'select' || !empty($parent['multiple'])
            || ($parent['listens'] ?? []) !== ['${ $.namespace }.${ $.namespace }:responseData' => 'setParsed']
            || !$this->required($name) || !$this->required($parent)
        ) {
            return null;
        }
        $parents = $this->flatten($parent['options'] ?? []);
        $defaults = $provider->getData()['config']['data'] ?? [];
        if (!$parents || !is_array($defaults) || (int) ($defaults['return_session_messages_only'] ?? 0) !== 1
            || array_intersect_key($defaults, array_flip(['id', 'entity_id', 'form_key', 'name', 'parent']))
        ) {
            return null;
        }
        $additional = [];
        foreach (array_diff_key($fields, array_flip(['name', 'parent', 'messages'])) as $field) {
            $config = $field->getConfiguration();
            if (!($config['visible'] ?? true) || !empty($config['componentDisabled'])) {
                continue;
            }
            $scope = (string) ($config['dataScope'] ?? '');
            $type = $config['formElement'] ?? '';
            $components = ['input' => 'Magento_Ui/js/form/element/abstract', 'textarea' => 'Magento_Ui/js/form/element/textarea'];
            if (!$field instanceof Field || ($components[$type] ?? null) !== ($config['component'] ?? '')
                || !preg_match('/\Adata(?:\.[a-z][a-z0-9_]*)+\z/', $scope)
                || array_filter(array_intersect_key($config, array_flip(['links', 'listens', 'imports', 'exports'])))
                || array_diff_key((array) ($config['validation'] ?? []), ['required-entry' => true])
            ) {
                return null;
            }
            $parts = explode('.', substr($scope, 5));
            $input = array_shift($parts) . ($parts ? '[' . implode('][', $parts) . ']' : '');
            if (isset($additional[$input]) || array_key_exists($input, $defaults) || in_array($input, ['name', 'parent', 'id', 'entity_id', 'form_key'], true)) {
                return null;
            }
            $additional[$input] = [
                'label' => (string) ($config['label'] ?? ''), 'type' => $type,
                'required' => !empty($config['required']) || !empty($config['validation']['required-entry']),
                'disabled' => !empty($config['disabled']), 'value' => is_scalar($config['value'] ?? null) ? $config['value'] : '',
            ];
        }
        return [
            'action' => $save,
            'nameLabel' => (string) $name['label'],
            'parentLabel' => (string) $parent['label'],
            'parents' => $parents,
            'defaults' => $defaults,
            'additional' => $additional,
        ];
    }

    private function required(array $config): bool
    {
        return !empty($config['required']) && ($config['validation'] ?? []) === ['required-entry' => true]
            && ($config['visible'] ?? true) && empty($config['disabled']) && empty($config['componentDisabled'])
            && !array_filter(array_intersect_key($config, array_flip(['links', 'imports', 'exports'])));
    }

    private function flatten(array $options, string $prefix = ''): array
    {
        $result = [];
        foreach ($options as $option) {
            $id = (string) ($option['value'] ?? '');
            if (!ctype_digit($id) || (int) $id <= 1 || empty($option['label'])) {
                continue;
            }
            $label = $prefix . (string) $option['label'];
            $result[$id] = $label;
            $result += $this->flatten($option['optgroup'] ?? [], $label . ' / ');
        }
        return $result;
    }
}
