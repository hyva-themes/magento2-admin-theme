<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Customer;

use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Backend\Block\Widget\Form as WidgetForm;
use Magento\Backend\Block\Widget\Grid;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Cart;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Orders;
use Magento\Customer\Block\Adminhtml\Edit\Tab\Newsletter\Grid as NewsletterGrid;
use Magento\Customer\Block\Adminhtml\Form\Element\Newsletter\Subscriptions;
use Magento\Customer\Controller\RegistryConstants;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\Element\Select;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Paypal\Block\Adminhtml\Customer\Edit\Tab\Agreement as AgreementGrid;
use Magento\Paypal\Controller\Adminhtml\Billing\Agreement\CustomerGrid;
use Magento\Review\Block\Adminhtml\Edit\Tab\Reviews as ReviewGrid;
use Magento\Review\Controller\Adminhtml\Customer\ProductReviews;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\System\Store;

class Activity
{
    public const VIEW = 'hyva_customer_view';
    public const REMOVE = 'hyva_customer_remove_item';
    public const REVIEWS = 'reviews';
    public const AGREEMENTS = 'agreements';
    public const RESOURCES = [self::REVIEWS => ProductReviews::ADMIN_RESOURCE, self::AGREEMENTS => CustomerGrid::ADMIN_RESOURCE];

    public function __construct(
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly LegacyGrid $grid,
        private readonly Registry $registry,
        private readonly Store $websites,
        private readonly StoreManagerInterface $stores
    ) {
    }

    public function prepare(Http $request, ThemeInterface $theme, int $id, string $view, ?string $newsletterXml): ?array
    {
        $key = RegistryConstants::CURRENT_CUSTOMER_ID;
        $original = $this->registry->registry($key);
        if ($original !== null && (int) $original !== $id) {
            return null;
        }
        if ($original === null) {
            $this->registry->register($key, $id);
        }

        try {
            $params = ['id' => $id, self::VIEW => $view];
            $state = [];
            $subscriptions = $websiteOptions = [];
            if ($view === 'newsletter') {
                $newsletter = $newsletterXml ? $this->newsletter($theme, $newsletterXml) : null;
                $grid = $newsletter?->getChildBlock('grid');
                if (!$this->matches($grid, NewsletterGrid::class) || ($subscriptions = $this->subscriptions($newsletter)) === null) {
                    return null;
                }
            } elseif ($view === 'cart') {
                $websiteId = $request->getParam('website_id', $this->stores->getDefaultStoreView()?->getWebsiteId());
                $websiteOptions = $this->websites->getWebsiteOptionHash();
                if ((!is_string($websiteId) && !is_int($websiteId)) || !ctype_digit((string) $websiteId)
                    || !array_key_exists((int) $websiteId, $websiteOptions)
                ) {
                    return null;
                }
                $state['website_id'] = (int) $websiteId;
                $grid = $this->cart($theme, (int) $websiteId);
            } elseif ($view === 'wishlist') {
                $grid = $this->wishlist($theme);
            } elseif ($view === self::REVIEWS) {
                $grid = $this->scopedGrid($theme, 'review_customer_productreviews', 'admin.customer.reviews', ReviewGrid::class);
                $grid?->setCustomerId($id);
            } elseif ($view === self::AGREEMENTS) {
                $grid = $this->scopedGrid(
                    $theme,
                    'paypal_billing_agreement_customergrid',
                    'customer.billing.agreement.grid',
                    AgreementGrid::class
                );
            } else {
                $grid = $this->orders($theme);
            }
            if (!$grid) {
                return null;
            }
            $grid->setUseAjax(false)->setData('row_link_label', __('View'));
            $prepared = $this->grid->prepare($grid, $request, $params + $state);
            if ($view === 'cart') {
                $websiteOptions = $this->cartWebsites($grid);
                if ($websiteOptions === null || ($websiteOptions && !array_key_exists($state['website_id'], $websiteOptions))) {
                    return null;
                }
            }

            return $prepared === null ? null : [
                'grid' => $prepared + ['routeParams' => $params, 'state' => $state, 'primaryColumn' => match ($view) {
                    'cart' => 'name',
                    'wishlist' => 'product_name',
                    self::REVIEWS => 'title',
                    self::AGREEMENTS => 'reference_id',
                    default => '',
                }],
                'subscriptions' => $subscriptions,
                'websites' => $websiteOptions,
                'websiteId' => $state['website_id'] ?? null,
            ];
        } finally {
            if ($original === null) {
                $this->registry->unregister($key);
            }
        }
    }

    public function subscriptionRows(int $id): ?array
    {
        $key = RegistryConstants::CURRENT_CUSTOMER_ID;
        $original = $this->registry->registry($key);
        if ($original !== null && (int) $original !== $id) {
            return null;
        }
        if ($original === null) {
            $this->registry->register($key, $id);
        }
        try {
            $newsletter = $this->layouts->create(['cacheable' => false])->createBlock(Newsletter::class);
            return $this->matches($newsletter, Newsletter::class) ? $this->readSubscriptionFields($newsletter) : null;
        } finally {
            if ($original === null) {
                $this->registry->unregister($key);
            }
        }
    }

    private function newsletter(ThemeInterface $theme, string $xml): ?Newsletter
    {
        $update = $this->updates->create(['theme' => $theme]);
        $update->addUpdate($xml);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);
        $newsletter = $layout->getBlock('newsletter');

        return $this->matches($newsletter, Newsletter::class) ? $newsletter : null;
    }

    private function orders(ThemeInterface $theme): ?Orders
    {
        $layout = $this->activityLayout($theme, 'customer_index_orders');
        $name = 'adminhtml.customer.edit.tab.orders';
        $orders = $layout->getBlock($name);

        return $this->matches($orders, Orders::class) && $layout->getChildNames('root') === [$name] ? $orders : null;
    }

    private function cart(ThemeInterface $theme, int $websiteId): ?Cart
    {
        $layout = $this->activityLayout($theme, 'customer_index_cart');
        $name = 'admin.customer.view.edit.cart';
        $cart = $layout->getBlock($name);
        if (!$this->matches($cart, Cart::class) || $layout->getChildNames('root') !== [$name]
            || $cart->getTemplate() !== 'Magento_Customer::tab/cart.phtml'
        ) {
            return null;
        }

        return $cart->setWebsiteId($websiteId)->setTemplate('Magento_Backend::widget/grid/extended.phtml');
    }

    private function cartWebsites(Cart $cart): ?array
    {
        if ($this->stores->isSingleStoreMode()) {
            return [];
        }
        $block = $cart->getChildBlock('website_filter_block');
        if (!$block instanceof WidgetForm || $block->getTemplate() !== 'Magento_Customer::tab/cart_website_filter_form.phtml') {
            return null;
        }
        $field = $block->getForm()?->getElement('website_filter');
        if (!$field instanceof Select || $field->getName() !== 'website_id') {
            return null;
        }
        $options = $field->getValues();
        return is_array($options) && !array_filter($options, static fn ($label): bool => !is_string($label)) ? $options : null;
    }

    private function wishlist(ThemeInterface $theme): ?Grid
    {
        $layout = $this->activityLayout($theme, 'customer_index_wishlist');
        $name = 'customer.wishlist.edit.tab';
        $wishlist = $layout->getBlock($name);
        $scripts = $wishlist ? $wishlist->getChildBlock('grid.js') : null;
        if (!$this->matches($wishlist, Grid::class) || $layout->getChildNames('root') !== [$name, 'configure.popup']
            || !$scripts || $scripts->getTemplate() !== 'Magento_Wishlist::customer/edit/tab/wishlist.phtml'
        ) {
            return null;
        }
        $wishlist->unsetChild('grid.js');

        return $wishlist;
    }

    private function scopedGrid(ThemeInterface $theme, string $handle, string $name, string $class): ?Grid
    {
        $layout = $this->activityLayout($theme, $handle);
        $grid = $layout->getBlock($name);

        return $this->matches($grid, $class) && $layout->getChildNames('root') === [$name] ? $grid : null;
    }

    private function activityLayout(ThemeInterface $theme, string $handle): LegacyLayout
    {
        $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => 'hyva_admin_customer_' . $handle]);
        $update->load([$handle]);
        $layout = $this->layouts->create(['cacheable' => false]);
        $layout->prepare($update);

        return $layout;
    }

    private function subscriptions(Newsletter $newsletter): ?array
    {
        if ($newsletter->getTemplate() !== 'Magento_Customer::tab/newsletter.phtml'
            || array_diff($newsletter->getLayout()->getChildNames($newsletter->getNameInLayout()), [
                $newsletter->getChildBlock('grid')?->getNameInLayout(),
            ])
        ) {
            return null;
        }

        return $this->readSubscriptionFields($newsletter);
    }

    private function readSubscriptionFields(Newsletter $newsletter): ?array
    {
        $newsletter->initForm();
        $form = $newsletter->getForm();
        $fieldset = $form?->getElement('base_fieldset');
        if (!$fieldset) {
            return null;
        }
        $multi = $form->getElement('subscription');
        if ($multi instanceof Subscriptions) {
            $rows = [];
            foreach ((array) $multi->getData('subscriptions') as $id => $row) {
                $rows[] = [
                    'id' => (int) $id,
                    'label' => (string) $row['website_name'],
                    'subscribed' => (bool) $row['status'],
                    'options' => (array) $row['store_options'],
                    'store' => (string) ($row['store_id'] ?? ''),
                    'updated' => (string) ($row['last_updated'] ?? ''),
                    'disabled' => (bool) $multi->getDisabled(),
                ];
            }

            return $rows;
        }
        foreach ($fieldset->getElements() as $element) {
            if (!preg_match('/\Asubscription_status_([1-9][0-9]*)\z/', (string) $element->getId(), $match)) {
                continue;
            }
            $id = $match[1];
            $store = $form->getElement('subscription_store_' . $id);

            return [[
                'id' => (int) $id,
                'label' => '',
                'subscribed' => (bool) $element->getValue(),
                'options' => (array) $store?->getValues(),
                'store' => (string) $store?->getValue(),
                'updated' => (string) $form->getElement('change_status_date_' . $id)?->getValue(),
                'disabled' => (bool) $element->getDisabled(),
            ]];
        }

        return [];
    }

    private function matches(mixed $block, string $class): bool
    {
        return is_object($block) && in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
