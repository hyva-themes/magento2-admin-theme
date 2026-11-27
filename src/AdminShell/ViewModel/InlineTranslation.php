<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\ViewModel;

use Magento\Backend\Controller\Adminhtml\Ajax\Translate;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Translate\Inline\ProviderInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;

class InlineTranslation implements ArgumentInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly ProviderInterface $inline
    ) {
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed(Translate::ADMIN_RESOURCE) && $this->inline->get()->isAllowed();
    }
}
