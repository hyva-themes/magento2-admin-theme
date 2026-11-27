<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Magento\Catalog\Model\Product;
use Magento\Downloadable\Block\Adminhtml\Catalog\Product\Composite\Fieldset\Downloadable;
use Magento\Downloadable\Model\Link;
use Magento\Downloadable\Model\Product\Type;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\InputException;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;

class OrderDownloadableConfiguration implements OrderCompositeConfigurationInterface
{
    private const FIELDSET = 'product.composite.fieldset.downloadable';
    private const TEMPLATE = 'Magento_Downloadable::product/composite/fieldset/downloadable.phtml';

    public function __construct(private readonly PriceCurrencyInterface $currency)
    {
    }

    public function prepare(Product $product, Quote $quote, LayoutInterface $layout, ?DataObject $saved = null): ?array
    {
        $block = $layout->getBlock(self::FIELDSET);
        if ($product->getTypeId() !== Type::TYPE_DOWNLOADABLE || !$product->isSalable()
            || !$block instanceof Downloadable
            || !in_array($block::class, [Downloadable::class, Downloadable::class . '\\Interceptor'], true)
            || $block->getTemplate() !== self::TEMPLATE || $layout->getChildNames(self::FIELDSET)
        ) {
            return null;
        }

        $block->setProduct($product);
        $separate = (bool) $block->getLinksPurchasedSeparately();
        if (!$block->hasLinks() || $separate !== (bool) $block->getLinkSelectionRequired()) {
            return null;
        }
        $selected = array_map('strval', array_filter((array) $saved?->getLinks(), 'is_scalar'));
        $links = [];
        foreach ($block->getLinks() as $link) {
            if (!$link instanceof Link || (int) $link->getId() <= 0) {
                return null;
            }
            $id = (int) $link->getId();
            $links[$id] = [
                'title' => (string) $link->getTitle(),
                'selected' => !$separate || in_array((string) $id, $selected, true),
                'price' => $separate ? $this->currency->convertAndFormat(
                    (float) $link->getPrice(),
                    false,
                    PriceCurrencyInterface::DEFAULT_PRECISION,
                    $quote->getStore(),
                    $quote->getQuoteCurrencyCode()
                ) : '',
                'sample' => $link->getSampleFile() || $link->getSampleUrl() ? $block->getLinkSampleUrl($link) : '',
            ];
        }

        return $links ? [
            'title' => (string) ($block->getLinksTitle() ?: __('Downloads')),
            'separate' => $separate,
            'links' => $links,
            'openSampleInNewWindow' => (bool) $block->getIsOpenInNewWindow(),
        ] : null;
    }

    public function fields(): array
    {
        return ['links'];
    }

    public function payload(array $configuration, array $submitted): array
    {
        $links = $submitted['links'] ?? [];
        if (!$configuration['separate'] && $links === []) {
            return [];
        }
        if (!is_array($links) || !array_is_list($links) || !$configuration['separate']) {
            throw new InputException(__('The available downloads changed. Open the configuration again.'));
        }
        if (!$links) {
            throw new InputException(__('Choose at least one download.'));
        }
        $selected = [];
        foreach ($links as $id) {
            if (!is_string($id) || !isset($configuration['links'][$id]) || isset($selected[$id])) {
                throw new InputException(__('The available downloads changed. Open the configuration again.'));
            }
            $selected[$id] = $id;
        }

        return ['links' => array_values($selected)];
    }

    public function acceptsItem(Item $item): bool
    {
        $links = $item->getOptionByCode('downloadable_link_ids');

        return $item->getProductType() === Type::TYPE_DOWNLOADABLE && $links
            && preg_match('/\A[1-9][0-9]*(?:,[1-9][0-9]*)*\z/', (string) $links->getValue()) === 1;
    }
}
