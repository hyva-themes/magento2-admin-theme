<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Sales\OrderProductConfiguration;
use Magento\Backend\Model\UrlInterface;
use Magento\Catalog\Model\Product;
use Magento\Customer\Controller\Adminhtml\Cart\Product\Composite\Cart\Update as UpdateCart;
use Magento\Customer\Controller\Adminhtml\Wishlist\Product\Composite\Wishlist\Update as UpdateWishlist;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\ResourceModel\QuoteItemRetriever;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Framework\Serialize\Serializer\Serialize;

class ItemConfiguration
{
    public const ITEM = 'hyva_customer_configure_item';
    public const TOKEN = 'hyva_customer_item_token';
    // Magento_Wishlist is often removed with a composer replace, and every legacy grid builds this class.
    private const WISHLIST_ITEM = \Magento\Wishlist\Model\Item::class;
    private const WISHLIST = \Magento\Wishlist\Model\Wishlist::class;
    // Grouped::TYPE_CODE, spelled out: reading the constant would load the optional Grouped Product module.
    private const GROUPED = 'grouped';

    public function __construct(
        private readonly Serialize $serializer,
        private readonly OrderProductConfiguration $options,
        private readonly CartRepositoryInterface $quotes,
        private readonly QuoteFactory $quoteFactory,
        private readonly QuoteItemRetriever $quoteItems,
        private readonly Manager $modules,
        private readonly ObjectManagerInterface $objects,
        private readonly StoreManagerInterface $stores,
        private readonly AuthorizationInterface $authorization,
        private readonly UrlInterface $urls,
        private readonly FormKey $formKey,
        private readonly EncryptorInterface $encryptor
    ) {
    }

    public function isAllowed(string $view): bool
    {
        return match ($view) {
            'cart' => $this->authorization->isAllowed(UpdateCart::ADMIN_RESOURCE)
                && $this->authorization->isAllowed('Magento_Cart::cart')
                && $this->authorization->isAllowed('Magento_Cart::manage'),
            'wishlist' => $this->authorization->isAllowed(UpdateWishlist::ADMIN_RESOURCE),
            default => false,
        };
    }

    public function candidate(string $view, Product $product): bool
    {
        return $this->isAllowed($view) && $this->options->candidate($product)
            && ($view === 'wishlist' || $product->getTypeId() !== self::GROUPED);
    }

    public function prepare(
        string $view,
        int $customer,
        int $id,
        int $website,
        ThemeInterface $theme,
        array $query
    ): array {
        $route = ['id' => $customer, Activity::VIEW => $view, '_query' => $query];
        $action = ['id' => $id];
        if ($view === 'cart' && $website) {
            $route['website_id'] = $website;
            $action += ['customer_id' => $customer, 'website_id' => $website];
        }
        $page = ['back' => $this->urls->getUrl('customer/index/edit', $route)];
        $configuration = $this->configuration($view, $customer, $id, $website, $theme);
        if (!$configuration) {
            return $page + ['error' => __('This item is unavailable for configuration. Return to the list to check its current state.')];
        }

        return $page + $configuration + [
            'action' => $this->urls->getUrl($view === 'cart'
                ? 'customer/cart_product_composite_cart/update' : 'customer/wishlist_product_composite_wishlist/update', $action),
            'formKey' => $this->formKey->getFormKey(),
            'customer' => $customer,
            'view' => $view,
        ];
    }

    public function configuration(string $view, int $customer, int $id, int $website, ThemeInterface $theme): ?array
    {
        if (!$customer || !$id || !$this->isAllowed($view)) {
            return null;
        }
        try {
            $source = $view === 'cart' ? $this->cart($customer, $id, $website) : $this->wishlist($customer, $id);
            if (!$source) {
                return null;
            }
            [$quote, $item, $list] = $source;
            $product = $item->getProduct();
            if (!$this->candidate($view, $product)
                || !in_array((int) $quote->getStore()->getWebsiteId(), array_map('intval', $product->getWebsiteIds()), true)
            ) {
                return null;
            }
            $saved = $item->getBuyRequest();
            $configuration = $this->options->prepare($product, $quote, $theme, $saved);
            if ($configuration === null) {
                return null;
            }
            if ($view === 'wishlist' && $configuration['type'] === self::GROUPED) {
                $configuration['composite']['wishlist'] = true;
            }

            return $configuration + [
                'name' => (string) $product->getName(),
                'qty' => $item->getQty() * 1,
                'token' => $this->encryptor->hash($this->serializer->serialize([
                    self::TOKEN, $this->formKey->getFormKey(), $view, $customer, $id, $website,
                    $list, $item->getStoreId(), $item->getProductId(), $item->getUpdatedAt(), $saved->getData(),
                ])),
            ];
        } catch (LocalizedException) {
            return null;
        }
    }

    private function cart(int $customer, int $id, int $website): ?array
    {
        $item = $this->quoteItems->getById($id);
        $store = $this->stores->getStore($item->getStoreId());
        if (!$website || (int) $store->getWebsiteId() !== $website || $item->getParentItemId()) {
            return null;
        }
        $quote = $this->quotes->getForCustomer($customer, [$store->getId()]);
        if (!$quote instanceof Quote || !$quote->getIsActive() || (int) $quote->getId() !== (int) $item->getQuoteId()
            || (int) $quote->getCustomerId() !== $customer || (int) $quote->getStore()->getWebsiteId() !== $website
        ) {
            return null;
        }
        $item = $quote->getItemById($id);
        return $item && !$item->isDeleted() ? [$quote, $item, (int) $quote->getId()] : null;
    }

    private function wishlist(int $customer, int $id): ?array
    {
        if (!$this->modules->isEnabled('Magento_Wishlist') || !class_exists(self::WISHLIST_ITEM)) {
            return null;
        }
        $item = $this->objects->create(self::WISHLIST_ITEM)->loadWithOptions($id);
        if (!$item->getWishlistId()) {
            return null;
        }
        $wishlist = $this->objects->create(self::WISHLIST)->load($item->getWishlistId());
        if ((int) $wishlist->getCustomerId() !== $customer || !$item->getStoreId()) {
            return null;
        }
        $store = $this->stores->getStore($item->getStoreId());
        $quote = $this->quoteFactory->create()->setStore($store)
            ->setQuoteCurrencyCode($store->getCurrentCurrencyCode());
        return [$quote, $item, (int) $wishlist->getId()];
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared customer item request helper.
    public static function positiveId(mixed $value): int
    {
        return (is_string($value) || is_int($value)) && preg_match('/\A[1-9][0-9]{0,9}\z/', (string) $value)
            ? (int) $value : 0;
    }

    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared customer item request helper.
    public static function gridQuery(Http $request): array
    {
        return array_intersect_key($request->getQueryValue(), array_fill_keys(['search', 'filters', 'paging', 'sorting'], true));
    }
}
