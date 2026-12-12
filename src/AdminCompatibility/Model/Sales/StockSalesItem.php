<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Downloadable\Block\Adminhtml\Sales\Items\Column\Downloadable\Name as DownloadableName;
use Magento\Framework\View\Element\Template;
use Magento\GroupedProduct\Block\Adminhtml\Items\Column\Name\Grouped as GroupedName;
use Magento\Sales\Block\Adminhtml\Items\AbstractItems;
use Magento\Sales\Block\Adminhtml\Items\Column\Name;
use Magento\Sales\Model\Order\Item;

class StockSalesItem
{
    public const GROUPED_AND_DOWNLOADABLE = ['grouped', 'downloadable'];
    public const GIFT_CARD = 'giftcard';
    // Adobe Commerce gift cards: the stock name column, which adds the gift card details to the item options.
    private const GIFT_CARD_NAME = \Magento\GiftCard\Block\Adminhtml\Sales\Items\Column\Name\Giftcard::class;

    public function priceText(string $html): string
    {
        $html = preg_replace('/\\s+/', ' ', $html);
        $html = preg_replace('~<br\\s*/?>|<span class="nobr">|</(?:div|small|p|li|tr)>~i', "\n", $html);
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode entities in Magento’s price renderer for plain text.
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return implode("\n", array_filter(array_map('trim', explode("\n", $text)), 'strlen'));
    }

    public function name(AbstractItems $renderer, Item $item, string $context = 'order'): ?Name
    {
        $name = $renderer->getColumnRenderer('name', $item->getProductType());
        $template = 'Magento_Sales::items/column/name.phtml';
        if ($name instanceof GroupedName && $this->matches($name, GroupedName::class, $template)) {
            $type = $item->getRealProductType();
            if (!$type) {
                return $name;
            }
            $name = $renderer->getColumnRenderer('name', $type);
        }
        if ($name instanceof DownloadableName) {
            $directory = match ($context) {
                'order' => '',
                'invoice', 'creditmemo' => $context . '/',
                default => null,
            };

            return $directory !== null
                && $this->matches($name, DownloadableName::class, 'Magento_Downloadable::sales/items/column/downloadable/' . $directory . 'name.phtml')
                ? $name : null;
        }

        return $name instanceof Name
            && ($this->matches($name, Name::class, $template) || $this->matches($name, self::GIFT_CARD_NAME, $template))
            ? $name : null;
    }

    public function downloads(DownloadableName $column, string $context = 'order'): array
    {
        $links = $column->getLinks();
        $items = [];
        foreach ($links->getPurchasedItems() as $link) {
            $item = ['title' => (string) $link->getLinkTitle()];
            $limit = $link->getNumberOfDownloadsBought();
            if ($context === 'order') {
                $item['usage'] = $link->getNumberOfDownloadsUsed() . ' / ' . ($limit ?: __('U'));
            } elseif ($context === 'invoice') {
                $item['usage'] = (string) ($limit ?: __('Unlimited'));
            }
            $items[] = $item;
        }

        return $items ? ['label' => $links->getLinkSectionTitle() ?: $column->getLinksTitle(), 'items' => $items] : [];
    }

    public function matches(Template $block, string $class, string $template): bool
    {
        return StockClass::is($block, $class) && $block->getTemplate() === $template;
    }
}
