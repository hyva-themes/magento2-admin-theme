<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Value;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;

/**
 * Bulk actions of the CMS page and block listings; \$actions lists listing => action => route and resource.
 */
class CmsBulkActions extends UiBulkActions
{

    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return isset($this->actions[$namespace][$name]);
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

        $definitions = $this->actions[$namespace] ?? [];
        $fields = ListingInput::postFields($component, $namespace);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            $name = $config['type'] ?? '';
            $definition = $definitions[$name] ?? null;
            if (!empty($config['actionDisable']) || !($config['visible'] ?? true)
                || ($definition && !$this->authorization->isAllowed($definition['resource']))
            ) {
                continue;
            }
            if (!$definition || ($config['url'] ?? null) !== $this->urls->getUrl($definition['route'])
                || ($config['component'] ?? null) !== 'uiComponent' || !Value::isText($config['label'] ?? null)
                || array_diff_key($config, array_flip(['type', 'url', 'label', 'confirm', 'actionDisable', 'visible', 'component']))
            ) {
                return null;
            }
            $message = $config['confirm']['message'] ?? match ($name) {
                'enable' => __('Enable the selected pages?'),
                'disable' => __('Disable the selected pages?'),
                default => null,
            };
            if (!Value::isText($message)) {
                return null;
            }
            $actions[$name] = [
                'url' => $config['url'],
                'label' => $config['label'],
                'message' => $message,
                'option' => [],
                'fields' => $fields,
            ];
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }
}
