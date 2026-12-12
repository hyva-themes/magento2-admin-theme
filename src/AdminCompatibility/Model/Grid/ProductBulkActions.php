<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Value;
use Magento\Catalog\Model\Product\Attribute\Source\Status;
use Magento\Catalog\Ui\Component\Product\MassAction;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;

/**
 * Bulk actions of the product listing; \$actions lists action => route and resource, with the status options enable
 * and disable in place of their status group.
 */
class ProductBulkActions extends UiBulkActions
{
    private const STATUSES = ['enable' => Status::STATUS_ENABLED, 'disable' => Status::STATUS_DISABLED];

    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return $name === 'status' || (isset($this->actions[$name]) && !isset(self::STATUSES[$name]));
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
        $status = self::STATUSES[$name] ?? null;
        $route = $this->actions[$name]['route'] ?? null;
        $resource = $this->actions[$name]['resource'] ?? 'Magento_Catalog::products';
        if (!empty($config['actionDisable']) || !($config['visible'] ?? true) || !$this->authorization->isAllowed($resource)) {
            return true;
        }
        if (!$route || !Value::isText($config['label'] ?? null)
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
        if (!Value::isText($message)) {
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
