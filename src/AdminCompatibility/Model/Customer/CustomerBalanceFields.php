<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Form\LegacyFields;
use Magento\Backend\Block\Store\Switcher\Form\Renderer\Fieldset\Element as StoreSwitcherElement;
use Magento\Backend\Block\Widget\Form as WidgetForm;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\Data\Form\Element\Fieldset;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The Update Balance fields of Magento_CustomerBalance's customer tab.
 *
 * Its scripts tie two stock fields together: the website choice lists that website's store views in "Send Email
 * Notification From the Following Store View", and that list is enabled only while "Notify Customer by Email" is
 * checked. The fields keep their names and values; the two behaviours travel as data for customer-form.js.
 */
class CustomerBalanceFields
{
    private const PREFIX = '_customerbalance';

    public function __construct(
        private readonly LegacyFields $fields,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function translate(WidgetForm $block): ?array
    {
        $form = $block->getForm();
        $fieldsets = $form ? array_values($form->getElements()->getIterator()->getArrayCopy()) : [];
        $fieldset = $fieldsets[0] ?? null;
        if (count($fieldsets) !== 1 || !$fieldset instanceof Fieldset || $fieldset->getId() !== 'storecredit_fieldset'
            || $fieldset->getBeforeElementHtml() || $fieldset->getAfterElementHtml()
        ) {
            return null;
        }
        $single = $this->stores->isSingleStoreMode();
        $expected = $single ? ['amount_delta', 'notify_by_email', 'comment']
            : ['website_id', 'amount_delta', 'notify_by_email', 'store_id', 'comment'];
        $elements = [];
        foreach ($fieldset->getElements() as $element) {
            $elements[(string) $element->getId()] = $element;
        }
        if (array_keys($elements) !== $expected) {
            return null;
        }

        $fields = [];
        $behavior = null;
        foreach ($elements as $id => $element) {
            if ($element->getReadonly() || $element->getDisabled()) {
                return null;
            }
            $field = match ($id) {
                'website_id' => $element->getData('onchange') === 'updateEmailWebsites()'
                    ? $this->fields->field((clone $element)->unsetData('onchange')) : null,
                'notify_by_email' => $this->notify($element, $single),
                'store_id' => null,
                default => $this->fields->field($element),
            };
            if ($id === 'store_id') {
                $behavior = $this->storeViews($element, $fields['website_id'] ?? null);
                if ($behavior === null) {
                    return null;
                }
                $field = $behavior['field'];
            }
            if ($field === null || $field['name'] !== 'customerbalance[' . $id . ']') {
                return null;
            }
            $fields[$id] = $field;
        }

        return [
            'groups' => [['label' => (string) $fieldset->getLegend(), 'fields' => array_values($fields)]],
            'hidden' => [],
            'behavior' => $behavior === null ? null : [
                'source' => 'customerbalance[website_id]',
                'target' => 'customerbalance[store_id]',
                'toggle' => 'customerbalance[notify_by_email]',
                'options' => $behavior['options'],
            ],
        ];
    }

    private function notify(AbstractElement $element, bool $single): ?array
    {
        $script = (string) $element->getData('after_element_html');
        if ($single ? $script !== '' : !str_contains($script, "$('" . self::PREFIX . "notify_by_email').disableSendemail")) {
            return null;
        }

        return $this->fields->field((clone $element)->unsetData('after_element_html'));
    }

    /**
     * The store views the original script lists for each website; the first one is selected, as there.
     */
    private function storeViews(AbstractElement $element, ?array $website): ?array
    {
        $renderer = $element->getRenderer();
        if ($website === null || !$renderer instanceof StoreSwitcherElement || $element->getType() !== 'select'
            || $element->getData('onchange') || $element->getBeforeElementHtml() || $element->getAfterElementHtml()
        ) {
            return null;
        }
        $options = [];
        foreach ($this->stores->getWebsites() as $websiteId => $entry) {
            $groups = [];
            foreach ($entry->getGroups() as $group) {
                $views = [];
                foreach ($group->getStores() as $storeId => $store) {
                    $views[] = ['value' => (string) $storeId, 'label' => (string) $store->getName()];
                }
                if ($views) {
                    $groups[] = ['label' => (string) $group->getName(), 'value' => $views];
                }
            }
            $options[(string) $websiteId] = $groups;
        }
        $current = $options[(string) $website['value']] ?? null;
        if (!$current) {
            return null;
        }

        return [
            'options' => $options,
            'field' => [
                'id' => 'legacy-form-' . $element->getId(),
                'name' => (string) $element->getName(),
                'scope' => (string) $element->getName(),
                'scopeLabel' => '',
                'label' => (string) $element->getLabel(),
                'notice' => '',
                'type' => 'select',
                'value' => (string) $current[0]['value'][0]['value'],
                'options' => $current,
                'required' => false,
                // Enabled while Notify Customer by Email is checked, as the original script does.
                'disabled' => true,
                'validation' => [],
                'omitUntouched' => false,
                'omitEmptySentinel' => false,
            ],
        ];
    }
}
