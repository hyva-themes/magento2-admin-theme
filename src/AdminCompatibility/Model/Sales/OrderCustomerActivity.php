<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Backend\Block\Widget\Button;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Catalog\Model\Product;
use Magento\Customer\Controller\Adminhtml\Wishlist\Product\Composite\Wishlist\Configure as ConfigureWishlist;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Module\Manager;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item as CartItem;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\AbstractSidebar;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Cart;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Compared;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Pcompared;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Pviewed;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Reorder;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Viewed;
use Magento\Sales\Block\Adminhtml\Order\Create\Sidebar\Wishlist;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Sales\ViewModel\Order\Create\SidebarPermissionCheck;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Wishlist\Model\Item as WishlistItem;
use Magento\Wishlist\Model\WishlistFactory;

class OrderCustomerActivity
{
    private const GROUPS = [
        'cart' => [Cart::class, 'add_cart_item'],
        'wishlist' => [Wishlist::class, 'add_wishlist_item'],
        'reorder' => [Reorder::class, 'add_order_item'],
        'viewed' => [Viewed::class, 'add'],
        'compared' => [Compared::class, 'add'],
        'pcompared' => [Pcompared::class, 'add'],
        'pviewed' => [Pviewed::class, 'add'],
    ];
    private const CONFIGURABLE_GROUPS = ['wishlist', 'compared', 'pcompared', 'pviewed'];

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly OrderQuoteProducts $context,
        private readonly OrderProductConfiguration $configuration,
        private readonly OrderCustomerActivityReturn $returns,
        private readonly AuthorizationInterface $authorization,
        private readonly SidebarPermissionCheck $permission,
        private readonly QuoteSession $session,
        private readonly CartRepositoryInterface $carts,
        private readonly WishlistFactory $wishlists,
        private readonly Manager $modules,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function groups(Quote $quote, ThemeInterface $theme): ?array
    {
        return $this->withGroups($quote, $theme, function (array $blocks) use ($quote): array {
            $groups = [];
            foreach ($blocks as $group => $block) {
                $items = $this->items($block, $quote);
                $rows = [];
                foreach ($items as $item) {
                    $rows[] = $this->row($block, $item, $quote);
                }
                $groups[$group] = [
                    'label' => (string) $block->getHeaderText(),
                    'rows' => $rows,
                    'canClear' => $this->hasClearButton($block) && (bool) $items,
                ];
            }

            return $groups;
        });
    }

    public function resolve(Quote $quote, ThemeInterface $theme, string $group, int $id, bool $remove = false): ?array
    {
        return $this->withGroups($quote, $theme, function (array $blocks) use ($quote, $group, $id, $remove): ?array {
            $block = $blocks[$group] ?? null;
            if (!$block || $id < 1 || ($remove && !$block->canRemoveItems())) {
                return null;
            }

            foreach ($this->items($block, $quote) as $item) {
                $itemId = $remove ? $block->getItemId($item) : $block->getIdentifierId($item);
                if ((int) $itemId === $id) {
                    $row = $this->row($block, $item, $quote);
                    return $remove || $row['canAdd'] ? $row : null;
                }
            }

            return null;
        });
    }

    public function canClearCart(Quote $quote, ThemeInterface $theme): bool
    {
        $cart = $this->withGroups($quote, $theme, function (array $blocks) use ($quote): ?array {
            $block = $blocks['cart'] ?? null;
            return $block && $this->hasClearButton($block) ? $this->items($block, $quote) : null;
        });

        return (bool) $cart;
    }

    public function configurationSource(Quote $quote, ThemeInterface $theme, string $group, int $id): ?array
    {
        if ($id < 1 || !in_array($group, self::CONFIGURABLE_GROUPS, true)) {
            return null;
        }

        return $this->withGroups($quote, $theme, function (array $blocks) use ($quote, $group, $id): ?array {
            $block = $blocks[$group] ?? null;
            if (!$block) {
                return null;
            }
            foreach ($this->items($block, $quote) as $item) {
                if ((int) $block->getIdentifierId($item) === $id) {
                    return $this->configurationDetails($block, $item, $this->scopedProduct($quote, $item));
                }
            }

            return null;
        });
    }

    private function withGroups(Quote $quote, ThemeInterface $theme, callable $read): ?array
    {
        $customerId = (int) $quote->getCustomerId();
        $storeId = (int) $quote->getStoreId();
        if (!$customerId || !$this->permission->isAllowed() || !$this->context->available()) {
            return $read([]);
        }
        if (!$quote->getId() || $quote->getIsActive() || (int) $quote->getId() !== (int) $this->session->getQuoteId()
            || $customerId !== (int) $this->session->getCustomerId() || $storeId !== (int) $this->session->getStoreId()
        ) {
            return null;
        }

        $previousStore = $this->stores->getStore()->getId();
        try {
            $this->stores->setCurrentStore($storeId);
            $this->returns->recover($quote);
            $blocks = $this->layoutGroups($theme);
            return $blocks === null ? null : $read($blocks);
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    private function layoutGroups(ThemeInterface $theme): ?array
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_order_customer_activity']);
        $update->load(['admin-1column', 'default', 'sales_order_create_load_block_sidebar']);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $sidebar = $layout->getBlock('sidebar');
        if (!$this->matches($sidebar, Sidebar::class)
            || $sidebar->getTemplate() !== 'Magento_Sales::order/create/sidebar.phtml'
        ) {
            return null;
        }
        if (!$this->allows($sidebar)) {
            return [];
        }

        $children = $layout->getChildBlocks('sidebar');
        if (count($children) !== count($layout->getChildNames('sidebar'))) {
            return null;
        }
        $groups = [];
        foreach ($children as $name => $block) {
            if (in_array($name, ['top_button', 'bottom_button'], true) && $this->matches($block, Button::class)
                && $block->getOnClick() === 'order.sidebarApplyChanges()'
            ) {
                continue;
            }
            [$class, $action] = self::GROUPS[$name] ?? [null, null];
            if (!$class || !$this->matches($block, $class) || $block->getDataId() !== $name
                || $block->getTemplate() !== 'Magento_Sales::order/create/sidebar/items.phtml'
                || $block->getSidebarStorageAction() !== $action
            ) {
                return null;
            }
            $groupChildren = $layout->getChildBlocks($block->getNameInLayout());
            if (count($groupChildren) !== count($layout->getChildNames($block->getNameInLayout()))
                || ($groupChildren && (array_keys($groupChildren) !== ['empty_customer_cart_button']
                    || !$this->hasClearButton($block)))
            ) {
                return null;
            }
            if ($sidebar->canDisplay($block) && $this->allows($block)
                && ($name !== 'wishlist' || $this->modules->isEnabled('Magento_Wishlist'))
                && (!in_array($name, ['pcompared', 'pviewed'], true) || $this->modules->isEnabled('Magento_Reports'))
            ) {
                $groups[$name] = $block;
            }
        }

        return $groups;
    }

    private function items(AbstractSidebar $block, Quote $quote): array
    {
        // The stock getters can create empty customer storage on a read.
        if ($block instanceof Cart) {
            try {
                $cart = $this->carts->getForCustomer((int) $quote->getCustomerId(), [(int) $quote->getStoreId()]);
            } catch (NoSuchEntityException) {
                $cart = null;
            }
            $block->setData('item_collection', $cart instanceof Quote && $cart->getIsActive()
                && (int) $cart->getId() !== (int) $quote->getId()
                && (int) $cart->getCustomerId() === (int) $quote->getCustomerId()
                && (int) $cart->getStoreId() === (int) $quote->getStoreId() ? $cart->getAllVisibleItems() : []);
        } elseif ($block instanceof Wishlist) {
            $wishlist = $this->wishlists->create()->loadByCustomerId((int) $quote->getCustomerId());
            $items = [];
            if ($wishlist->getId()) {
                $store = $quote->getStore();
                $wishlist->setStore($store)->setSharedStoreIds($store->getWebsite()->getStoreIds());
                $items = $wishlist->getItemCollection()->getItems();
                $transferred = (array) (($this->session->getTransferredItems() ?? [])['wishlist'] ?? []);
                $items = array_filter($items, static fn (DataObject $item): bool => !in_array($item->getId(), $transferred));
            }
            $block->setData('item_collection', $items);
        }

        return $block->getItems();
    }

    private function row(AbstractSidebar $block, DataObject $item, Quote $quote): array
    {
        $id = (int) $block->getIdentifierId($item);
        $product = $this->scopedProduct($quote, $item);
        $priceProduct = $block->canDisplayPrice() ? $block->getProduct($item) : null;
        $canChoose = $id > 0 && $product && !$block->isConfigurationRequired($item->getTypeId());
        $canAdd = $canChoose && match (true) {
            $item instanceof CartItem => !$item->getOptionByCode('additional_options')
                && $this->configuration->acceptsItem($item),
            $item instanceof OrderItem => !$item->getProductOptionByCode('additional_options'),
            $item instanceof Product => OrderQuoteProducts::acceptsProduct($product),
            default => true,
        };

        return [
            'id' => $id,
            'removeId' => $block->canRemoveItems() ? ((int) $block->getItemId($item) ?: null) : null,
            'name' => (string) $item->getName(),
            'sku' => (string) ($item->getSku() ?: $product?->getSku() ?? ''),
            'qty' => $block->canDisplayItemQty() ? (float) $block->getItemQty($item) : null,
            'price' => $priceProduct instanceof Product
                // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode entities in the stock price display for plain text.
                ? html_entity_decode(strip_tags($block->getItemPrice($priceProduct)), ENT_QUOTES | ENT_HTML5, 'UTF-8')
                : null,
            'canAdd' => $canAdd,
            'canConfigure' => $id > 0 && $this->configurationDetails($block, $item, $product) !== null,
        ];
    }

    private function scopedProduct(Quote $quote, DataObject $item): ?Product
    {
        $id = (int) ($item instanceof Product ? $item->getId() : $item->getProductId());
        return $id > 0 ? $this->configuration->find($id, $quote) : null;
    }

    private function configurationDetails(AbstractSidebar $block, DataObject $item, ?Product $product): ?array
    {
        if (!in_array($block->getDataId(), self::CONFIGURABLE_GROUPS, true)
            || !$product || !$this->configuration->candidate($product)
        ) {
            return null;
        }
        if (!$block instanceof Wishlist) {
            return $item instanceof Product && (int) $product->getId() === (int) $block->getIdentifierId($item)
                ? ['product' => $product, 'saved' => null, 'qty' => 1.0, 'removeId' => null, 'wishlistId' => null]
                : null;
        }

        $id = (int) $block->getItemId($item);
        if (!$item instanceof WishlistItem || !$block->canRemoveItems() || $id < 1 || !$item->getWishlistId()
            || $id !== (int) $block->getIdentifierId($item)
            || !$this->authorization->isAllowed(ConfigureWishlist::ADMIN_RESOURCE)
        ) {
            return null;
        }
        try {
            $saved = $item->getBuyRequest();
        } catch (\InvalidArgumentException) {
            return null;
        }

        $files = $this->configuration->wishlistFiles($product, $item, $saved);
        if ($files === null) {
            return null;
        }

        return [
            'product' => $product,
            'saved' => $saved,
            'qty' => (float) ($saved->getQty() ?: 1),
            'removeId' => $id,
            'wishlistId' => (int) $item->getWishlistId(),
            'files' => $files,
            'fileSourceOptions' => $files ? array_map(
                static fn (DataObject $option): string => (string) $option->getValue(),
                $item->getOptionsByCode()
            ) : [],
        ];
    }

    private function hasClearButton(AbstractSidebar $block): bool
    {
        $button = $block->getChildBlock('empty_customer_cart_button');
        return $block instanceof Cart && $block->canRemoveItems() && $this->matches($button, Button::class)
            && str_starts_with((string) $button->getOnClick(), 'order.clearShoppingCart(');
    }

    private function allows(Sidebar|AbstractSidebar $block): bool
    {
        $check = $block->getData('sideBarPermissionCheck');
        return $check instanceof SidebarPermissionCheck && $check->isAllowed();
    }

    private function matches(mixed $block, string $class): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
