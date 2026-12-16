<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Hyva\AdminCompatibility\Model\Form\FormSectionDraftInterface;
use Hyva\AdminCompatibility\Model\Form\FormSectionInterface;
use Hyva\AdminCompatibility\Model\Form\NativeSection;
use Magento\Catalog\Model\Category;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\ManagerInterface as EventManager;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\BlockInterface;
use Magento\Framework\View\Element\UiComponentInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Adobe Commerce's Category Permissions as a section of the native category editor.
 *
 * The fieldset only has its grid where Magento_CatalogPermissions is enabled, switched on in the configuration and the
 * admin has its ACL resource; the section checks the same three itself and needs no Commerce class to load. The rows,
 * the parent category's values, the websites a limited role may use and the read-only state come from Magento's own
 * permissions block, after Magento_AdminGws has adjusted it as it does before printing it. The template posts what
 * Magento's grid posts: `permissions[n][…]` for new, changed and removed rows only.
 */
class PermissionsSection implements FormSectionInterface, FormSectionDraftInterface
{
    public const TEMPLATE = 'Hyva_AdminCompatibility::category/permissions.phtml';
    public const RECORD_KEYS = ['permissions'];
    private const FORM = 'category_form';
    private const FIELDSET = 'category_permissions';
    private const MODULE = 'Magento_CatalogPermissions';
    private const RESOURCE = 'Magento_CatalogPermissions::catalog_magento_catalogpermissions';
    private const CONFIG = \Magento\CatalogPermissions\App\ConfigInterface::class;
    private const BLOCK = \Magento\CatalogPermissions\Block\Adminhtml\Catalog\Category\Tab\Permissions::class;
    private const GRID = 'Magento_CatalogPermissions/js/dynamic-rows/permissions';

    public function __construct(
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry,
        private readonly LayoutInterface $layout,
        private readonly EventManager $events,
        private readonly PermissionRules $rules
    ) {
    }

    public function translate(UiComponentInterface $section, ?array $record, string $namespace): ?NativeSection
    {
        if ($namespace !== self::FORM || $section->getName() !== self::FIELDSET || !$this->isAvailable()) {
            return null;
        }
        $category = $this->registry->registry('category');
        $grid = $section->getComponent('category_permissions_container')?->getComponent('permissions');
        $rowTemplate = $grid?->getComponent('record');
        $config = (array) $grid?->getData('config');
        if (!$category instanceof Category || !$rowTemplate || ($config['component'] ?? '') !== self::GRID
            || ($config['deleteProperty'] ?? '') !== PermissionRules::DELETE_PROPERTY
            || (string) ($config['deleteValue'] ?? '') !== PermissionRules::DELETE_VALUE
            || count($section->getChildComponents()) !== 1
            || count($section->getComponent('category_permissions_container')->getChildComponents()) !== 1
        ) {
            return null;
        }
        $children = array_map(
            static fn (UiComponentInterface $child): array => (array) $child->getData('config'),
            $rowTemplate->getChildComponents()
        );
        $columns = $this->rules->columns($children);
        $block = $columns ? $this->permissionsBlock() : null;
        if ($block === null) {
            return null;
        }
        $codes = array_column($columns['grants'], 'code');
        $permissions = [];
        if ($category->getId()) {
            foreach ($block->getPermissionCollection() as $permission) {
                $permissions[] = $permission->getData();
            }
        }
        $label = (string) ($section->getData('config/label') ?: __('Category Permissions'));
        $additional = (array) ($block->getAdditionConfigData() ?? []);

        return new NativeSection(self::TEMPLATE, [
            'label' => $label,
            'columns' => $columns,
            'rows' => array_map(
                static fn (array $values): array => ['values' => $values, 'changed' => false, 'deleted' => false],
                $this->rules->rows($permissions, $codes)
            ),
            'parents' => (array) $block->getParentPermissions(),
            'limitedWebsites' => array_map('strval', (array) ($additional['limited_website_ids'] ?? [])),
            'readonly' => (bool) $block->isReadonly(),
            'unique' => array_values(array_map('strval', (array) ($config['uniqueFields'] ?? []))),
        ], self::RECORD_KEYS, $label);
    }

    public function restore(NativeSection $section, array $values): ?NativeSection
    {
        if (!array_key_exists('permissions', $values)) {
            return $section;
        }
        $data = $section->data;
        $saved = array_column(array_filter($data['rows'], static fn (array $row): bool => $row['values']['id'] !== ''), 'values');
        $rows = $data['readonly'] ? null
            : $this->rules->restore($saved, $values['permissions'], array_column($data['columns']['grants'], 'code'));

        return $rows === null ? null : new NativeSection(
            $section->template,
            ['rows' => $rows] + $data,
            $section->recordKeys,
            $section->label,
            $section->handles
        );
    }

    /**
     * Whether Magento shows the grid: the module is enabled, switched on, and the admin may manage permissions.
     */
    private function isAvailable(): bool
    {
        if (!$this->modules->isEnabled(self::MODULE) || !interface_exists(self::CONFIG) || !class_exists(self::BLOCK)
            || !$this->authorization->isAllowed(self::RESOURCE)
        ) {
            return false;
        }

        return (bool) $this->objects->get(self::CONFIG)->isEnabled();
    }

    /**
     * Magento's permissions block, adjusted for a limited role as Magento_AdminGws adjusts it before it is printed.
     */
    private function permissionsBlock(): ?BlockInterface
    {
        $block = $this->layout->createBlock(self::BLOCK);
        if (!$block instanceof BlockInterface || !method_exists($block, 'getParentPermissions')
            || !method_exists($block, 'getPermissionCollection') || !method_exists($block, 'isReadonly')
        ) {
            return null;
        }
        $this->events->dispatch('adminhtml_block_html_before', ['block' => $block]);

        return $block;
    }
}
