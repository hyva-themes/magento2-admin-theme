<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\Result\Page;

class FragmentResponse
{
    public function __construct(
        private readonly Http $request,
        private readonly ManagerInterface $events,
        private readonly InlineInterface $inlineTranslation
    ) {
    }

    public function isRequested(string $header): bool
    {
        return $this->request->isGet() && $this->request->getHeader($header) === 'fragment';
    }

    public function render(Page $page, HttpInterface $response, string $block, string $header): Page
    {
        $this->events->dispatch('layout_render_before');
        $this->events->dispatch('layout_render_before_' . $this->request->getFullActionName());
        $output = $page->getLayout()->renderElement($block);
        $this->inlineTranslation->processResponseBody($output);

        $response->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        $response->setHeader('Cache-Control', 'private, no-store', true);
        $response->setHeader('Vary', $header);
        $response->setHeader($header, 'fragment', true);
        $response->setBody($output);

        return $page;
    }
}
