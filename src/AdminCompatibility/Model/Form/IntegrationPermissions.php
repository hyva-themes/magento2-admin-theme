<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminFoundation\Model\StockClass;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Integration\Block\Adminhtml\Integration\Activate\Permissions\Tab\Webapi as ReadonlyWebapi;
use Magento\Integration\Block\Adminhtml\Integration\Edit\Tab\Webapi;

class IntegrationPermissions
{
    public const SCOPE = 'hyva_integration_edit_tab_scope';
    public const EFFECTIVE = 'hyva_integration_edit_tab_effective_permissions';
    public const API = 'integration_edit_tab_webapi';
    public const CONFIG_API = 'integration_config_edit_tab_webapi';

    public function __construct(
        private readonly PermissionScope $scope,
        private readonly array $accessModes = []
    ) {
    }

    public function prepare(LegacyLayout $layout, bool $readOnly, bool $review = false): ?array
    {
        $api = $layout->getBlock(self::API);
        $configApi = $layout->getBlock(self::CONFIG_API);
        if (!$this->matches($configApi, ReadonlyWebapi::class, 'Magento_Integration::integration/activate/permissions/tab/webapi.phtml')
            || $layout->getChildNames(self::API) || $layout->getChildNames(self::CONFIG_API)
        ) {
            return null;
        }
        $advanced = $this->accessModes
            && $this->matches($api, $this->accessModes['class'], $this->accessModes['template']);
        if (!$advanced && !$this->matches($api, Webapi::class, 'Magento_Integration::resourcetree.phtml')) {
            return null;
        }
        $scope = $layout->getBlock(self::SCOPE);
        $scopeData = $scope ? $this->scope->prepare($scope) : null;
        if ($scope && $scopeData === null) {
            return null;
        }
        $effective = $layout->getBlock(self::EFFECTIVE);
        if ($effective && (!$this->accessModes
            || !$this->matches($effective, $this->accessModes['effectiveClass'], $this->accessModes['effectiveTemplate'])
            || $layout->getChildNames(self::EFFECTIVE))
        ) {
            return null;
        }
        $useEditableTree = !$readOnly || $review;
        $all = $useEditableTree ? $api->isEverythingAllowed() : $configApi->isEverythingAllowed();
        $tree = $useEditableTree ? $api->getTree() : json_decode($configApi->getResourcesTreeJson(), true, 512, JSON_THROW_ON_ERROR);
        $tree = $this->tree($tree, $review);
        if ($tree === null) {
            return null;
        }
        $options = $advanced ? $api->getResourceAccessModeOptions() : [
            ['value' => 'custom', 'label' => __('Custom')],
            ['value' => 'all', 'label' => __('All')],
        ];

        return [
            'all' => $all,
            'resources' => $tree,
            'scope' => $scopeData,
            'effective' => $effective && $effective->canShowTab() ? $effective->getEffectivePermissions() : null,
            'options' => $options,
            'modeName' => $advanced ? $this->accessModes['modeField'] : null,
            'roleName' => $advanced ? $this->accessModes['rolesField'] : null,
            'mode' => $advanced && $useEditableTree ? $api->getResourceAccessMode() : ($all ? 'all' : 'custom'),
            'roles' => $advanced && $useEditableTree ? $api->getRoleOptions() : [],
            'selectedRoles' => $advanced && $useEditableTree ? $api->getSelectedRoleIds() : [],
        ];
    }

    private function tree(array $nodes, bool $selectedOnly): ?array
    {
        $tree = [];
        foreach ($nodes as $node) {
            if (!is_string($node['id'] ?? null) || $node['id'] === '' || !isset($node['text'])
                || !is_array($node['children'] ?? null) || ($children = $this->tree($node['children'], $selectedOnly)) === null
            ) {
                return null;
            }
            $selected = (bool) ($node['state']['selected'] ?? false);
            if ($selectedOnly && !$selected && !$children) {
                continue;
            }
            $tree[] = [
                'id' => $node['id'],
                'label' => (string) $node['text'],
                'selected' => $selected,
                'children' => $children,
            ];
        }
        return $tree;
    }

    private function matches(mixed $block, string $class, string $template): bool
    {
        return $block instanceof AbstractBlock && StockClass::is($block, $class)
            && $block->getTemplate() === $template;
    }
}
