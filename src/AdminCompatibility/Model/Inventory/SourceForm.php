<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Inventory;

use Hyva\AdminFoundation\Model\Routing\RouteCapabilityInterface;
use Magento\Backend\Model\Session;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\InventoryAdminUi\Controller\Adminhtml\Source\Edit;
use Magento\InventoryAdminUi\Ui\Component\Control\Source\SaveSplitButton;
use Magento\InventoryAdminUi\Ui\DataProvider\SourceDataProvider;
use Magento\Ui\Component\DataSource;
use Magento\Ui\Component\Form\Field;
use Magento\Ui\Component\Form\Fieldset;
use Psr\Log\LoggerInterface;

class SourceForm implements RouteCapabilityInterface, ArgumentInterface
{
    private const FORM_NAMESPACE = 'inventory_source_form';
    private const PICKUP = '${ $.provider }:data.general.extension_attributes.is_pickup_location_active';
    private const PICKUP_JS = 'Magento_InventoryInStorePickupAdminUi/js/form/';
    private ?array $prepared = null;

    public function __construct(
        private readonly UiFormFields $fields,
        private readonly Session $session,
        private readonly UrlInterface $urls,
        private readonly AuthorizationInterface $authorization,
        private readonly LoggerInterface $logger,
        private readonly SourceDraft $drafts
    ) {
    }

    public function prepare(RequestInterface $request): bool
    {
        $code = $request->getParam('source_code');
        $isNew = $request instanceof Http && $request->getFullActionName() === 'inventory_source_new';
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()
            || ($isNew ? $code !== null : (!is_string($code) || $code === '' || strlen($code) > 255))
            || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        $legacyDraft = $this->session->getSourceFormData();
        $isolated = $isNew && $this->drafts->flow($request) !== null;
        if ($isolated && $legacyDraft !== null) {
            $this->session->unsSourceFormData();
        }
        try {
            $this->prepared = $this->prepareForm($request, $code);
        } catch (LocalizedException | \InvalidArgumentException $exception) {
            $this->logger->debug('Cannot translate Magento’s Inventory Source form.', ['exception' => $exception]);
        } finally {
            if (($isolated || $this->prepared === null) && $legacyDraft !== null) {
                $this->session->setSourceFormData($legacyDraft);
            }
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareForm(Http $request, ?string $code): ?array
    {
        $buttons = $this->fields->config(self::FORM_NAMESPACE)['arguments']['data']['buttons'] ?? [];
        $back = $this->urls->getUrl('inventory/source/index');
        $action = $this->urls->getUrl('inventory/source/save');
        if (array_diff(array_keys($buttons), ['back', 'reset', 'save'])
            || ($buttons['back']['url'] ?? null) !== $back || ($buttons['reset']['class'] ?? null) !== 'reset'
            || ($buttons['save'] ?? null) !== SaveSplitButton::class
        ) {
            return null;
        }
        $form = $this->fields->create(self::FORM_NAMESPACE);
        $provider = $form?->getContext()->getDataProvider();
        if (!$provider instanceof SourceDataProvider || $provider->getPrimaryFieldName() !== 'source_code'
            || $provider->getRequestFieldName() !== 'source_code'
            || ($provider->getConfigData()['submit_url'] ?? null) !== $action
        ) {
            return null;
        }
        $source = $form->getDataSourceData()['data'] ?? [];
        $record = $source['general'] ?? [];
        if (!is_array($record) || ($code !== null && (($record['source_code'] ?? '') !== $code
            || ($record['id_field_name'] ?? null) !== 'source_code'))
        ) {
            return null;
        }

        $draft = $this->drafts->prepare($request, $code);
        $groups = $this->groups($form, $record, $draft['values']);
        if (!$groups) {
            return null;
        }
        $hidden = [];
        if ($code !== null) {
            foreach (['source_code' => $code, 'id_field_name' => 'source_code'] as $key => $value) {
                $hidden[] = $this->fields->translate(['formElement' => 'hidden', 'dataScope' => $key], [$key => $value], 'general');
            }
        }

        return [
            'groups' => $groups,
            'hidden' => $hidden,
            'backUrl' => $back,
            'action' => $draft['action'],
            'reset' => $draft['reset'],
            'saveOptions' => $draft['saveOptions'],
            // Values of a refused save: the form starts with unsaved changes.
            'draft' => (bool) $draft['values'],
        ];
    }

    private function groups(UiComponentInterface $form, array $record, array $draft): ?array
    {
        $groups = $seen = [];
        foreach ($this->ordered($form) as $group) {
            if ($group instanceof DataSource) {
                continue;
            }
            $config = (array) $group->getData('config');
            $pickup = $group->getName() === 'pickup_location'
                && ($config['component'] ?? '') === self::PICKUP_JS . 'components/fieldset'
                && ($config['imports'] ?? null) === ['visible' => self::PICKUP];
            if (!$group instanceof Fieldset || ($config['dataScope'] ?? '') !== 'general'
                || (!empty($config['imports']) && !$pickup)
                || (!$pickup && !in_array($config['component'] ?? '', ['', 'Magento_Ui/js/form/components/fieldset'], true))
                || !empty($config['links']) || !empty($config['exports']) || !empty($config['listens'])
                || !is_string($config['label'] ?? null)
            ) {
                return null;
            }
            $fields = [];
            $countries = $regions = [];
            foreach ($this->ordered($group) as $child) {
                if (!$child instanceof Field || $child->getChildComponents()) {
                    return null;
                }
                $source = (array) $child->getData('config');
                if (($source['formElement'] ?? null) !== 'wysiwyg') {
                    $child->prepare();
                    $source = (array) $child->getData('config');
                }
                $name = $source['dataScope'] ?? $child->getName();
                if (!is_string($name) || isset($seen[$name]) || in_array($name, ['id_field_name', 'disable_source_code'], true)) {
                    return null;
                }
                $seen[$name] = true;
                if ((!($source['visible'] ?? true) && $name !== 'region') || !empty($source['componentDisabled'])) {
                    continue;
                }
                $data = $this->field($source, $record, $draft, $name, $pickup);
                if ($data === null) {
                    return null;
                }
                if ($name === 'country_id') {
                    foreach ($data['options'] as $choice) {
                        $countries[$choice['value']] = [
                            'visible' => $choice['is_region_visible'] ?? true,
                            'required' => $choice['is_region_required'] ?? false,
                        ];
                    }
                }
                if ($name === 'region_id') {
                    foreach ($data['options'] as $choice) {
                        if (is_string($choice['country_id'] ?? null)) {
                            $regions[$choice['country_id']][] = ['value' => $choice['value'], 'label' => (string) $choice['label']];
                        }
                    }
                    $country = $fields['country_id']['value'] ?? $record['country_id'] ?? '';
                    $data['options'] = [reset($data['options']), ...($regions[$country] ?? [])];
                }
                $fields[$name] = $data;
            }
            if (isset($fields['region_id'])) {
                if (!$countries || !$regions || !isset($fields['region'])) {
                    return null;
                }
                $fields['region_id']['sourceRegion'] = ['countries' => $countries, 'regions' => $regions];
            }
            $groups[] = ['label' => $config['label'], 'fields' => array_values($fields)];
        }

        return isset($seen['source_code'], $seen['name'], $seen['country_id'], $seen['postcode']) ? $groups : null;
    }

    private function field(array $config, array $record, array $draft, string $name, bool $pickup): ?array
    {
        $requiredForPickup = in_array($name, ['phone', 'city', 'street'], true)
            && ($config['component'] ?? '') === self::PICKUP_JS . 'element/conditional-required'
            && ($config['imports'] ?? null) === ['required' => self::PICKUP];
        $rich = $pickup && $name === 'extension_attributes.frontend_description'
            && ($config['formElement'] ?? '') === 'wysiwyg'
            && ($config['wysiwygConfigData'] ?? []) === [
                'add_variables' => false, 'add_widgets' => false, 'add_images' => true,
                'add_directives' => true, 'is_pagebuilder_enabled' => false,
            ];
        if ($requiredForPickup) {
            unset($config['imports'], $config['component']);
        } elseif ($name === 'source_code') {
            if (($config['imports'] ?? null) !== ['disabled' => '${ $.provider }:data.general.disable_source_code']) {
                return null;
            }
            unset($config['imports']);
            $config['disabled'] = !empty($record['disable_source_code']) || !empty($config['disabled']);
        } elseif ($name === 'region_id') {
            if (($config['component'] ?? '') !== 'Magento_InventoryAdminUi/js/form/element/region'
                || ($config['customEntry'] ?? '') !== 'region'
                || ($config['filterBy'] ?? []) !== ['target' => '${ $.provider }:${ $.parentScope }.country_id', 'field' => 'country_id']
            ) {
                return null;
            }
            unset($config['component'], $config['customEntry'], $config['filterBy']);
        } elseif ($rich) {
            $config['formElement'] = 'textarea';
        }
        $values = $draft;
        foreach (explode('.', $name) as $part) {
            $values = is_array($values) ? ($values[$part] ?? null) : null;
        }
        $field = $values !== null && empty($config['disabled'])
            ? $this->fields->translate($config, $draft, 'general') : null;
        $field ??= $this->fields->translate($config, $record, 'general');
        if ($field === null) {
            return null;
        }
        if ($rich) {
            $field['type'] = 'wysiwyg';
            $field['allowWidgets'] = false;
            $field['visualMode'] = 'default';
        }

        return $field + ['sourcePickupField' => $pickup, 'sourcePickupRequired' => $requiredForPickup];
    }

    private function ordered(UiComponentInterface $component): array
    {
        $children = $component->getChildComponents();
        uasort($children, static fn ($first, $second): int =>
            (int) $first->getData('config/sortOrder') <=> (int) $second->getData('config/sortOrder'));

        return $children;
    }
}
