<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Hyva\AdminShell\Model\Attention\Action;
use Hyva\AdminShell\Model\Attention\ActionSerializer;
use Hyva\AdminShell\Model\Attention\HtmlSanitizer;
use Hyva\AdminShell\Model\Attention\Item;
use Hyva\AdminShell\Model\Attention\ItemPool;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class Attention implements ArgumentInterface
{
    public function __construct(
        private readonly ItemPool $pool,
        private readonly ActionSerializer $serializer,
        private readonly HtmlSanitizer $sanitizer,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * @return Item[]
     */
    public function getItems(): array
    {
        return $this->pool->getItems();
    }

    public function countUrgent(): int
    {
        return $this->pool->countUrgent();
    }

    /**
     * @return array{tag: string, label: string, style: string, newTab: bool, attributes: array<string, string>}|null
     */
    public function serialize(Action $action): ?array
    {
        return $this->serializer->serialize($action);
    }

    public function getDescriptionHtml(Item $item): string
    {
        return $item->descriptionHtml === null ? '' : $this->sanitizer->sanitize($item->descriptionHtml);
    }

    public function getPreview(Item $item): string
    {
        $description = $item->descriptionHtml !== null
            ? $this->sanitizer->toText($item->descriptionHtml)
            : (string) $item->description;
        return trim((string) $item->title . ' ' . $description);
    }

    public function getDismissUrl(): string
    {
        return $this->urlBuilder->getUrl('hyva_admin_attention/item/dismiss');
    }

    public function getItemsUrl(): string
    {
        return $this->urlBuilder->getUrl('hyva_admin_attention/panel/items');
    }
}
