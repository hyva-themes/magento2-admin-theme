<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Review;

use Magento\Framework\AuthorizationInterface;
use Magento\Review\Controller\Adminhtml\Product;
use Magento\Review\Model\Review;

class ReviewAccess
{
    public const PENDING = 'Magento_Review::pending';

    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function canManageAll(): bool
    {
        return class_exists(Product::class) && $this->authorization->isAllowed(Product::ADMIN_RESOURCE);
    }

    public function canManageReviews(): bool
    {
        return class_exists(Review::class) && ($this->canManageAll() || $this->authorization->isAllowed(self::PENDING));
    }

    public function canEdit(Review $review): bool
    {
        return $this->canManageAll() || ((int) $review->getStatusId() === Review::STATUS_PENDING
            && $this->authorization->isAllowed(self::PENDING));
    }
}
