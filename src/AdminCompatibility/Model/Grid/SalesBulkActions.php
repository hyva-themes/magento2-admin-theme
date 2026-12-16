<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Hyva\AdminFoundation\Model\Value;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;

/**
 * Bulk actions of the sales listings; \$actions lists listing => action => route, resource and whether it downloads.
 */
class SalesBulkActions extends UiBulkActions
{
    public function __construct(
        AuthorizationInterface $authorization,
        UrlInterface $urls,
        array $actions = [],
        private readonly ?PreparedAdminAction $preparedAction = null
    ) {
        parent::__construct($authorization, $urls, $actions);
    }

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
        $scope = $contract['scope'] ?? [];
        $fields = $scope + ListingInput::postFields($component, $namespace);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            $name = $config['type'] ?? '';
            $definition = $definitions[$name] ?? null;
            if (!empty($config['actionDisable']) || !($config['visible'] ?? true)
                || ($definition && !$this->authorization->isAllowed($definition['resource']))
            ) {
                continue;
            }
            if (!$definition || !is_string($config['url'] ?? null)
                || ($scope && ($config['pdfAction'] ?? null) !== $definition['route'])
                || ($config['component'] ?? null) !== 'uiComponent' || !Value::isText($config['label'] ?? null)
                || array_diff_key($config, array_flip([
                    'type', 'url', 'label', 'confirm', 'actionDisable', 'visible', 'component', ...($scope ? ['pdfAction'] : []),
                ]))
            ) {
                return null;
            }
            // Extensions can replace a download's POST target without changing the selection or action type.
            if ($config['url'] !== $this->urls->getUrl($definition['route'], $scope)) {
                if ($scope || empty($definition['download'])) {
                    return null;
                }
                $target = $this->preparedAction?->adminTarget($config['url'], 'POST');
                if ($target === null) {
                    return null;
                }
                if (isset($target['resource']) && !$this->authorization->isAllowed($target['resource'])) {
                    continue;
                }
            }
            $message = $config['confirm']['message'] ?? match ($name) {
                'cancel' => __('Cancel the selected orders?'),
                'hold_order' => __('Put the selected orders on hold?'),
                'unhold_order' => __('Release the selected orders from hold?'),
                default => __('Download documents for the selected records?'),
            };
            if (!Value::isText($message)) {
                return null;
            }
            $actions[$name] = [
                'url' => $config['url'], 'label' => $config['label'], 'message' => $message,
                'option' => [], 'fields' => $fields, 'download' => !empty($definition['download']),
            ];
        }

        return $actions ? self::selection($id, $actions, $fields) : [];
    }
}
