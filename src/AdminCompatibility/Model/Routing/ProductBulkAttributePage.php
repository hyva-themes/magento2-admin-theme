<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Attributes;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Draft;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Inventory;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Selection;
use Hyva\AdminFoundation\Model\Routing\PostPageCapabilityInterface;
use Magento\Backend\Block\Store\Switcher;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Action\Attribute as Editor;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Action\Attribute\Tab\Attributes as AttributeTab;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Action\Attribute\Tab\Inventory as InventoryTab;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Action\Attribute\Tab\Websites;
use Magento\Catalog\Block\Adminhtml\Product\Edit\Action\Attribute\Tabs;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Edit;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class ProductBulkAttributePage implements PostPageCapabilityInterface, ArgumentInterface
{
    public const ROUTE = 'catalog/product_action_attribute/';
    public const ACTION = 'catalog_product_action_attribute_edit';
    private const TOOLBAR = 'page.actions.toolbar';

    private bool $controllerReady = false;
    private ?array $prepared = null;

    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly DesignInterface $design,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly Selection $selection,
        private readonly Attributes $attributes,
        private readonly Inventory $inventory,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly Draft $draft
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        if ($isView || $this->request->getFullActionName() !== self::ACTION) {
            return null;
        }
        $this->controllerReady = true;
        $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);

        return $this->prepared !== null ? [$isView, ['isIsolated' => true] + $arguments] : null;
    }

    public function acceptsPostPage(Http $request): bool
    {
        return $request->getParam('namespace') === 'product_listing'
            && is_array($request->getParam('filters')) && $request->getParam('filters');
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        $store = $request->getParam('store', 0);
        $ids = $this->selection->getIds();
        if (!$this->controllerReady || !$request instanceof Http || $request->isAjax() || !$ids
            || $request->getFullActionName() !== self::ACTION || !$this->authorization->isAllowed(Edit::ADMIN_RESOURCE)
            || (!is_int($store) && !is_string($store)) || !ctype_digit((string) $store)
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }
        try {
            $this->prepared = $this->prepareEditor($theme, $ids, (int) $store);
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate the Magento bulk product attribute editor.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    private function prepareEditor(ThemeInterface $theme, array $ids, int $store): ?array
    {
        $args = ['theme' => $theme, 'cacheSuffix' => 'hyva_admin_product_bulk_attribute'];
        $action = $this->updates->create($args);
        $action->load([self::ACTION]);
        if ($action->asSimplexml()->xpath('//head|//uiComponent|//move')) {
            return null;
        }
        $update = $this->updates->create($args);
        $update->load(['admin-2columns-left', 'default', self::ACTION]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $blocks = [
            'attribute' => [Editor::class, 'Magento_Catalog::catalog/product/edit/action/attribute.phtml'],
            'attributes_tabs' => [Tabs::class, 'Magento_Backend::widget/tabs.phtml'],
            'store_switcher' => [Switcher::class, 'Magento_Backend::store/switcher.phtml'],
            'tab_attributes' => [AttributeTab::class, 'Magento_Backend::widget/form.phtml'],
            'tab_inventory' => [InventoryTab::class, 'Magento_Catalog::catalog/product/edit/action/inventory.phtml',
                'Magento_InventoryCatalogAdminUi::catalog/product/edit/action/inventory.phtml'],
            'tab_websites' => [Websites::class, 'Magento_Catalog::catalog/product/edit/action/websites.phtml'],
        ];
        foreach ($blocks as $name => $templates) {
            $block = $layout->getBlock($name);
            if (!$block || $this->blockClass($block) !== array_shift($templates) || !in_array($block->getTemplate(), $templates, true)
                || ($name !== 'attributes_tabs' && $layout->getChildNames($name))
            ) {
                return null;
            }
        }
        $buttons = array_map(static fn (string $button): string => self::TOOLBAR . '.' . $button . '_button', ['back', 'reset', 'save']);
        if ($layout->getChildNames('content') !== ['attribute'] || $layout->getChildNames('left') !== ['attributes_tabs']
            || $layout->getChildNames('page.main.actions') !== ['store_switcher', self::TOOLBAR]
            || $layout->getChildNames('attributes_tabs') !== ['tab_attributes', 'tab_inventory', 'tab_websites']
            || $layout->getBlock('attributes_tabs')->getTabsIds() !== ['attributes', 'inventory', 'websites']
            || $layout->getChildNames(self::TOOLBAR) !== $buttons
            || array_filter($buttons, fn (string $name): bool => $this->blockClass($layout->getBlock($name)) !== Button::class)
        ) {
            return null;
        }
        /** @var Switcher $switcher */
        $switcher = $layout->getBlock('store_switcher');
        $scopes = $this->getScopes($switcher);
        if (!array_key_exists($store, array_column($scopes, null, 'id'))) {
            return null;
        }
        $block = $layout->getBlock('tab_attributes');
        $block->setTemplate('')->toHtml();
        $form = $block->getForm();
        $inventory = $layout->getBlock('tab_inventory');
        $websites = $layout->getBlock('tab_websites');
        if (!$form instanceof Form || ($attributeFields = $this->attributes->translate($form)) === null
            || ($inventoryFields = $this->inventory->translate($inventory)) === null
        ) {
            return null;
        }
        $params = ['store' => $store];
        $fingerprint = $this->selection->getFingerprint($ids, $store);
        $fields = $block->canShowTab() && !$block->isHidden() ? $attributeFields : [];
        $websiteFields = $websites->canShowTab() && !$websites->isHidden() ? $this->getWebsites($websites) : [];
        if ($this->request->isGet()) {
            $this->draft->clear($this->request->getQuery(Draft::RESET), $fingerprint);
        }
        $token = $this->request->getQuery(Draft::TOKEN);
        $draft = $this->draft->get($token, $fingerprint);
        $restored = $draft === null ? null : $this->draft->restore($draft, $fields, $websiteFields);
        $reset = $restored === null ? $params : $params + ['_query' => [Draft::RESET => $token]];

        return [
            'attributes' => $restored['attributes'] ?? $fields,
            'inventory' => $inventory->canShowTab() && !$inventory->isHidden() ? $inventoryFields : [],
            'websites' => $restored['websites'] ?? $websiteFields,
            'store' => $store,
            'scopes' => $scopes,
            'selected' => count($ids),
            'fingerprint' => $fingerprint,
            'draftToken' => $restored === null ? null : $token,
            'save' => $layout->getBlock('attribute')->getSaveUrl(),
            'validate' => $this->urls->getUrl(self::ROUTE . 'validate', $params),
            'back' => $this->urls->getUrl('catalog/product/index', $params),
            'reset' => $this->urls->getUrl(self::ROUTE . 'edit', $reset),
        ];
    }

    private function getScopes(Switcher $switcher): array
    {
        $scopes = $switcher->hasDefaultOption() ? [[
            'id' => 0, 'label' => $switcher->getDefaultSelectionName(), 'group' => '',
            'url' => $this->urls->getUrl(self::ROUTE . 'edit', ['store' => 0]),
        ]] : [];
        if (!$switcher->isStoreSwitchEnabled()) {
            return $scopes;
        }
        foreach ($switcher->getWebsites() as $website) {
            foreach ($switcher->getStoreGroups($website) as $group) {
                foreach ($switcher->getStores($group) as $store) {
                    $id = (int) $store->getId();
                    $scopes[] = [
                        'id' => $id, 'label' => $store->getName(),
                        'group' => $website->getName() . ' / ' . $group->getName(),
                        'url' => $this->urls->getUrl(self::ROUTE . 'edit', ['store' => $id]),
                    ];
                }
            }
        }

        return $scopes;
    }

    private function getWebsites(Websites $block): array
    {
        $websites = [];
        foreach ($block->getWebsiteCollection() as $website) {
            $stores = [];
            foreach ($block->getGroupCollection($website) as $group) {
                foreach ($block->getStoreCollection($group) as $store) {
                    $stores[] = $store->getName();
                }
            }
            $websites[] = [
                'id' => (int) $website->getId(), 'label' => $website->getName(),
                'stores' => $stores, 'disabled' => (bool) $block->getWebsitesReadonly(),
            ];
        }

        return $websites;
    }

    private function blockClass(object $block): string
    {
        $parent = get_parent_class($block);
        return $block::class === $parent . '\\Interceptor' ? $parent : $block::class;
    }
}
