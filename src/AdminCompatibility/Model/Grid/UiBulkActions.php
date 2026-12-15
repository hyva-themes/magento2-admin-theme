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
use Magento\Framework\Serialize\Serializer\Serialize;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Ui\Component\Listing\Columns;
use Magento\Ui\Component\MassAction;
use Magento\Ui\Component\MassAction\Columns\Column as Selection;

class UiBulkActions
{
    /**
     * @param array $actions The route and ACL resource of each action the listing's own subclass knows, configured in
     *     di.xml (this class reads them from the listing's bulk contract instead).
     */
    public function __construct(
        protected readonly AuthorizationInterface $authorization,
        protected readonly UrlInterface $urls,
        protected readonly array $actions = []
    ) {
    }

    public function ownsAction(string $namespace, string $name, array $contract): bool
    {
        return isset($contract['actions'][$name]) || ($name === 'edit' && isset($contract['inlineEditLabel']));
    }

    public function translate(?UiComponentInterface $component, Columns $columns, string $namespace, array $contract): ?array
    {
        $id = $contract['id'];
        if (!$component instanceof MassAction || !$this->supports($component, $columns, $id)) {
            return null;
        }

        $scope = $contract['scope'] ?? [];
        $filterFields = !empty($contract['filteredSelection']) ? $scope + ListingInput::postFields($component, $namespace) : null;
        $fields = $filterFields ?? ($scope + ['namespace' => $namespace]);
        $actions = [];
        foreach ($component->getConfiguration()['actions'] ?? [] as $config) {
            $name = $config['type'] ?? '';
            if ($name === 'edit' && isset($contract['inlineEditLabel'])
                && ($config['label'] ?? null) === $contract['inlineEditLabel']
            ) {
                continue;
            }
            $definition = $contract['actions'][$name] ?? null;
            $message = $config['confirm']['message'] ?? $definition['message'] ?? null;
            // Magento's default mass-action callback submits a form even when isAjax is set.
            if (!$definition || ($config['url'] ?? null) !== $this->urls->getUrl($definition['route'])
                || ($config['component'] ?? null) !== 'uiComponent'
                || !Value::isText($config['label'] ?? null)
                || !Value::isText($message)
                || !is_bool($config['isAjax'] ?? false)
                || array_diff_key($config, array_flip([
                    'type', 'url', 'label', 'confirm', 'actionDisable', 'component', 'isAjax',
                ]))
            ) {
                return null;
            }
            if (empty($config['actionDisable']) && $this->authorization->isAllowed($definition['resource'])) {
                $actions[$name] = [
                    'url' => $config['url'],
                    'label' => $config['label'],
                    'message' => $message,
                    'option' => [],
                    'fields' => $fields,
                ];
            }
        }

        return $actions ? self::selection($id, $actions, $filterFields) : [];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared bulk selection descriptor.
    public static function selection(string $id, array $actions, ?array $fields = null): array
    {
        $selection = [
            'id' => $id,
            'field' => 'selected',
            'selectionFormat' => 'array',
            'actions' => $actions,
        ];
        if ($fields !== null) {
            $selection['excludedSelection'] = true;
            $serialized = (new Serialize())->serialize($fields);
            $selection['selectionScope'] = hash('sha256', $serialized);
        }

        return $selection;
    }

    protected function supports(UiComponentInterface $component, Columns $columns, string $id): bool
    {
        $selections = array_filter($columns->getChildComponents(), static fn ($column): bool => $column instanceof Selection);
        return in_array($component->getData('config/component'), [
            'Magento_Ui/js/grid/tree-massactions', 'Magento_Ui/js/grid/massactions',
        ], true)
            && count($selections) === 1 && reset($selections)->getData('config/indexField') === $id;
    }
}
