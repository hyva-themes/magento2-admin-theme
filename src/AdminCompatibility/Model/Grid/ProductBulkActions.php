<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Ui\Component\Product\MassAction;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;

class ProductBulkActions extends UiBulkActions
{
    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return in_array($name, ['status', 'delete', 'attributes', 'assign-sources', 'unassign-sources', 'inventory-transfer'], true);
    }

    public function translate(?UiComponentInterface $component, Columns $columns, string $namespace, array $contract): ?array
    {
        $id = $contract['id'];
        if ($component === null || $component->getData('config/componentDisabled') || $component->getData('config/visible') === false) {
            return [];
        }
        if (!$component instanceof MassAction || !$this->supports($component, $columns, $id)) {
            return null;
        }

        $fields = ListingInput::postFields($component, $namespace);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            if (!empty($config['actionDisable']) || !($config['visible'] ?? true)) {
                continue;
            }
            if (($config['component'] ?? null) !== 'uiComponent') {
                return null;
            }
            $options = [$config];
            if (($config['type'] ?? '') === 'status') {
                if (!is_array($config['actions'] ?? null) || array_diff_key($config, array_flip([
                    'type', 'label', 'component', 'actions', 'visible', 'actionDisable',
                ]))) {
                    return null;
                }
                $options = $config['actions'];
            }
            foreach ($options as $option) {
                if (!is_array($option) || !$this->addAction($actions, $option, $fields)) {
                    return null;
                }
            }
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }

    private function addAction(array &$actions, array $config, array $fields): bool
    {
        $name = $config['type'] ?? '';
        $status = match ($name) {
            'enable' => Status::STATUS_ENABLED,
            'disable' => Status::STATUS_DISABLED,
            default => null,
        };
        $route = match ($name) {
            'delete' => 'catalog/product/massDelete',
            'enable', 'disable' => 'catalog/product/massStatus',
            'attributes' => 'catalog/product_action_attribute/edit',
            'assign-sources' => 'inventorycatalog/source/bulkAssign',
            'unassign-sources' => 'inventorycatalog/source/bulkUnassign',
            'inventory-transfer' => 'inventorycatalog/inventory/bulkTransfer',
            default => null,
        };
        $resource = $name === 'attributes' ? 'Magento_Catalog::update_attributes' : 'Magento_Catalog::products';
        if (!empty($config['actionDisable']) || !($config['visible'] ?? true) || !$this->authorization->isAllowed($resource)) {
            return true;
        }
        if (!$route || !$this->isText($config['label'] ?? null)
            || ($config['url'] ?? null) !== $this->urls->getUrl($route, $status === null ? [] : ['status' => $status])
            || array_diff_key($config, array_flip(['type', 'url', 'label', 'confirm', 'actionDisable', 'visible', 'component']))
        ) {
            return false;
        }

        $message = $config['confirm']['message'] ?? match ($name) {
            'enable' => __('Enable the selected products?'),
            'disable' => __('Disable the selected products?'),
            'attributes' => __('Open the attribute editor for the selected products?'),
            default => null,
        };
        if (!$this->isText($message)) {
            return false;
        }
        $actions[$name] = [
            'url' => $config['url'],
            'label' => $config['label'],
            'message' => $message,
            'option' => [],
            'fields' => $fields,
        ];
        return true;
    }
}
