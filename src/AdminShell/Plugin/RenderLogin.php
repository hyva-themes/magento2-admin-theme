<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Hyva\AdminShell\Model\LoginPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Translate\InlineInterface;
use Magento\Framework\View\Result\Page;

class RenderLogin
{
    public function __construct(
        private readonly Http $request,
        private readonly LoginPage $login,
        private readonly ManagerInterface $events,
        private readonly InlineInterface $inlineTranslation,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): Page
    {
        $action = $this->request->getFullActionName();
        if (!$response instanceof HttpInterface || !$this->login->supports($action) || !$this->currentTheme->isEnabled()) {
            return $proceed($response);
        }

        $document = $this->login->prepare($page, $action);
        if ($document === null) {
            return $proceed($response);
        }

        $this->events->dispatch('layout_render_before');
        $this->events->dispatch('layout_render_before_' . $action);
        $output = $document->toHtml();
        $this->inlineTranslation->processResponseBody($output);
        $response->setHeader('Content-Type', 'text/html; charset=UTF-8', true);
        $response->setHeader('Cache-Control', 'private, no-store', true);
        $response->appendBody($output);
        return $page;
    }
}
