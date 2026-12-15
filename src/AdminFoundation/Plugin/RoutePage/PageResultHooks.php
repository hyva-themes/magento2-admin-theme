<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin\RoutePage;

use Hyva\AdminFoundation\Model\Routing\RoutePages;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\View\Result\Page;

/**
 * Runs the current action's page hooks on Result\Page::renderResult (see PageHooksInterface).
 */
class PageResultHooks
{
    public function __construct(private readonly RoutePages $pages)
    {
    }

    public function aroundRenderResult(Page $result, callable $proceed, ResponseInterface $response)
    {
        $next = $proceed;
        foreach (array_reverse($this->pages->for('aroundRenderResult', $result)) as $page) {
            $next = static fn (ResponseInterface $response) => $page->aroundRenderResult($result, $next, $response);
        }

        return $next($response);
    }
}
