<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminCompatibility\Model\Customer\Addresses;
use Hyva\AdminFoundation\Model\Value;
use Magento\Customer\Controller\Adminhtml\Address\MassDelete;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class CustomerAddressBulkActions extends UiBulkActions
{
    public const ROUTE = 'customer/address/massDelete';

    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return $name === 'delete';
    }

    public function translate(?UiComponentInterface $component, Columns $columns, string $namespace, array $contract): ?array
    {
        $id = $contract['id'];
        $customer = (int) ($component?->getContext()->getRequestParam('parent_id') ?? 0);
        if (!$component instanceof MassAction || !$customer || !$this->supports($component, $columns, $id)
            || $namespace !== Addresses::LISTING_NAMESPACE
        ) {
            return null;
        }
        $actions = $component->getConfiguration()['actions'] ?? [];
        if (!$actions || !$this->authorization->isAllowed(MassDelete::ADMIN_RESOURCE)) {
            return [];
        }
        $action = $actions[0] ?? [];
        if (count($actions) !== 1 || ($action['type'] ?? '') !== 'delete' || ($action['isAjax'] ?? null) !== true
            || ($action['component'] ?? '') !== 'uiComponent' || ($action['url'] ?? '') !== $this->urls->getUrl(self::ROUTE)
            || !Value::isText($action['label'] ?? null) || !Value::isText($action['confirm']['message'] ?? null)
            || array_diff_key($action, array_flip(['type', 'url', 'label', 'confirm', 'actionDisable', 'component', 'isAjax']))
        ) {
            return null;
        }
        if (!empty($action['actionDisable'])) {
            return [];
        }

        $fields = ListingInput::postFields($component, $namespace)
            + ['parent_id' => (string) $customer, Addresses::MARKER => '1'];
        return self::selection($id, ['delete' => [
            'url' => $this->urls->getUrl(self::ROUTE, ['parent_id' => $customer]),
            'label' => $action['label'],
            'message' => $action['confirm']['message'],
            'option' => [],
            'fields' => $fields,
        ]], $fields);
    }

    protected function supports(UiComponentInterface $component, Columns $columns, string $id): bool
    {
        if ($component->getData('config/component') !== 'Magento_Customer/js/grid/massactions') {
            return false;
        }
        $selections = array_filter($columns->getChildComponents(), static fn ($column): bool => $column instanceof Selection);

        return count($selections) === 1 && reset($selections)->getData('config/indexField') === $id;
    }
}
