<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\AuthorizationInterface;
use Magento\Newsletter\Controller\Adminhtml\Template;

class NewsletterQueueContext implements LegacyGridContextInterface
{
    public function __construct(private readonly AuthorizationInterface $authorization)
    {
    }

    public function prepare(callable $read): ?array
    {
        return $this->authorization->isAllowed(Template::ADMIN_RESOURCE) ? $read() : null;
    }
}
