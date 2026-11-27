<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\QuickSearch\Action;

use Hyva\AdminImprovements\Api\QuickSearch\SearchActionInterface;
use Hyva\AdminImprovements\Api\QuickSearch\SearchContext;
use Magento\Backend\Controller\Adminhtml\Cache\FlushSystem;
use Magento\Framework\App\Cache\Frontend\Pool;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\ManagerInterface;

class FlushCache implements SearchActionInterface
{
    public const CODE = 'flush_cache';

    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Pool $cacheFrontends,
        private readonly ManagerInterface $events
    ) {
    }

    public function isAllowed(): bool
    {
        return $this->authorization->isAllowed(FlushSystem::ADMIN_RESOURCE);
    }

    public function getConfirmation(): string
    {
        return (string) __('Flush Magento-generated cache for all store views?');
    }

    public function execute(SearchContext $context): string
    {
        foreach ($this->cacheFrontends as $frontend) {
            $frontend->clean();
        }
        $this->events->dispatch('adminhtml_cache_flush_system');

        return (string) __('The Magento cache storage has been flushed.');
    }
}
