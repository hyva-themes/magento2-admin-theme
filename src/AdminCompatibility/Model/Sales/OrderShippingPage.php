<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Magento\Backend\Block\Template;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\InventoryInStorePickupSalesAdminUi\ViewModel\CreateOrder\SourcesForm;
use Magento\Sales\Block\Adminhtml\Order\Create\Shipping\Method;
use Magento\Sales\Block\Adminhtml\Order\Create\Shipping\Method\Form;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Helper\Data as Tax;
use Psr\Log\LoggerInterface;

class OrderShippingPage
{
    public const HANDLE = 'hyva_admin_order_shipping';
    private const PICKUP_BLOCK = 'order.create.shipping.method.sources_form';
    private const FORM_BLOCK = 'order.create.shipping.method.form';

    public function __construct(
        private readonly OrderQuoteProducts $context,
        private readonly OrderQuoteShipping $shipping,
        private readonly ProcessorFactory $updates,
        private readonly LegacyLayoutFactory $layouts,
        private readonly StoreManagerInterface $stores,
        private readonly OrderQuoteTotals $totals,
        private readonly LoggerInterface $logger
    ) {
    }

    public function prepare(ThemeInterface $theme): ?array
    {
        $previousStore = $this->stores->getStore()->getId();
        try {
            $quote = $this->shipping->getQuote();
            if (!$quote) {
                return null;
            }
            $this->stores->setCurrentStore($quote->getStoreId());
            $update = $this->updates->create(['theme' => $theme, 'cacheSuffix' => self::HANDLE]);
            $update->load(['admin-1column', 'default', 'sales_order_create_load_block_shipping_method']);
            $layout = $this->layouts->create(['cacheable' => false]);
            $layout->prepare($update);
            $wrapper = $layout->getBlock('shipping_method');
            $form = $layout->getBlock(self::FORM_BLOCK);
            if (!$this->matches($wrapper, Method::class, 'Magento_Sales::order/create/abstract.phtml')
                || !$this->matches($form, Form::class, 'Magento_Sales::order/create/shipping/method/form.phtml')
                || $layout->getChildNames(self::FORM_BLOCK)
                || array_diff($layout->getChildNames('shipping_method'), [self::FORM_BLOCK, self::PICKUP_BLOCK])
            ) {
                return null;
            }
            $pickup = $layout->getBlock(self::PICKUP_BLOCK);
            if ($pickup && (!$this->matches($pickup, Template::class, 'Magento_InventoryInStorePickupSalesAdminUi::order/create/shipping/method/sources_form.phtml')
                || !$this->matchesSourcesForm($pickup->getViewModel())
                || $layout->getChildNames(self::PICKUP_BLOCK))
            ) {
                return null;
            }
            $address = $quote->getShippingAddress();
            $groups = $this->rates($form, (int) $quote->getStoreId());
            $totals = $this->totals->prepare($quote);
            if ($groups === null || $totals === null) {
                return null;
            }
            $selected = $form->getActiveMethodRate();
            $pickupRate = $address->getShippingRateByCode(OrderQuotePickup::METHOD);
            $locations = $pickup && $pickupRate && !$pickupRate->getErrorMessage()
                && $this->shipping->isActiveCarrier($pickupRate, (int) $quote->getStoreId())
                ? $this->shipping->pickup()->locations($quote) : [];
            $location = $this->shipping->pickup()->selected($quote, $locations);
            if ($location) {
                $address = $this->shipping->pickup()->address($quote, $location);
            }
            $destination = array_filter([
                implode(' ', array_filter([$address->getFirstname(), $address->getLastname()])),
                implode(', ', (array) $address->getStreet()),
                implode(', ', array_filter([$address->getCity(), $address->getRegion(), $address->getPostcode(), $address->getCountryId()])),
            ]);

            return $this->context->requestContext($quote) + [
                'stage' => 'shipping', 'groups' => $groups, 'totals' => $totals,
                'selected' => $selected && !$selected->getErrorMessage() && (!$this->shipping->usesPickup($selected) || $location)
                    && $this->shipping->isActiveCarrier($selected, (int) $quote->getStoreId()),
                'pickupLocations' => array_map(static fn ($source): string => (string) $source->getName(), $locations),
                'pickupCode' => $location?->getSourceCode() ?? '',
                'pickupName' => $location?->getName() ?? '',
                'destination' => $destination,
                'back' => $this->context->url('index', [OrderAddressesPage::PARAM => 'addresses']),
                'payment' => $this->context->url('index', [OrderAddressesPage::PARAM => 'payment']),
            ];
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento order draft shipping.', ['exception' => $error]);
            return null;
        } finally {
            $this->stores->setCurrentStore($previousStore);
        }
    }

    private function rates(Form $form, int $storeId): ?array
    {
        $tax = $form->getData('taxHelper');
        if (!$tax instanceof Tax) {
            return null;
        }

        $groups = [];
        foreach ($form->getShippingRates() as $code => $rates) {
            $choices = [];
            foreach ($rates as $rate) {
                if (!$this->shipping->isActiveCarrier($rate, $storeId)) {
                    continue;
                }
                $error = (string) $rate->getErrorMessage();
                $price = $error ? '' : $this->price($form->getShippingPrice((float) $rate->getPrice(), $tax->displayShippingPriceIncludingTax()));
                $incl = !$error && $tax->displayShippingBothPrices() ? $this->price($form->getShippingPrice((float) $rate->getPrice(), true)) : '';
                $choices[] = [
                    'code' => (string) $rate->getCode(),
                    'label' => (string) ($rate->getMethodTitle() ?: $rate->getMethodDescription()),
                    'price' => $price, 'incl' => $incl !== $price ? $incl : '', 'error' => $error,
                    'pickup' => $this->shipping->usesPickup($rate), 'selected' => $form->isMethodActive($rate->getCode()),
                ];
            }
            if ($choices) {
                $groups[] = ['label' => (string) $form->getCarrierName($code), 'rates' => $choices];
            }
        }

        return $groups;
    }

    private function price(string $html): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode entities from the stock shipping label for plain text.
        return html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }

    private function matches(mixed $block, string $class, string $template): bool
    {
        return $block instanceof $class && in_array($block::class, [$class, $class . '\\Interceptor'], true)
            && $block->getTemplate() === $template;
    }

    private function matchesSourcesForm(mixed $viewModel): bool
    {
        return $viewModel instanceof SourcesForm
            && in_array($viewModel::class, [SourcesForm::class, SourcesForm::class . '\\Interceptor'], true);
    }
}
