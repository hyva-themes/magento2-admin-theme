<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\FragmentResponse;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Page;

class RenderBulkNotifications
{
    private const HEADER = 'X-Hyva-Admin-Bulk-Notifications';
    private const BLOCK = 'hyva.admin.bulk.notifications';

    public function __construct(private readonly FragmentResponse $fragments)
    {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        if ($response instanceof HttpInterface && $this->fragments->isRequested(self::HEADER)
            && $page->getLayout()->getBlock(self::BLOCK)
        ) {
            return $this->fragments->render($page, $response, self::BLOCK, self::HEADER);
        }

        return $proceed($response);
    }
}
