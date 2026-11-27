<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote\Item;
use Magento\Wishlist\Model\Item as WishlistItem;
use Magento\Wishlist\Model\Wishlist;

class OrderWishlistMoveGuard
{
    private ?Item $source = null;

    public function protect(Item $source, callable $proceed): mixed
    {
        $previous = $this->source;
        $this->source = $source;
        try {
            return $proceed();
        } finally {
            $this->source = $previous;
        }
    }

    public function afterAddNewItem(Wishlist $wishlist, mixed $result): mixed
    {
        if ($this->source === null) {
            return $result;
        }

        // The order move otherwise removes the draft line even if this call returned an error string.
        if (!$result instanceof WishlistItem || !$result->getId() || $result->getHasError()
            || (int) $result->getWishlistId() !== (int) $wishlist->getId()
            || (int) $result->getProductId() !== (int) $this->source->getProductId()
            || (int) $wishlist->getCustomerId() !== (int) $this->source->getQuote()->getCustomerId()
        ) {
            throw new LocalizedException(__('Magento could not add this product to the wish list. The draft item was kept.'));
        }

        return $result;
    }
}
