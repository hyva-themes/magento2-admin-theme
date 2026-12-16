<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin\RoutePage;

use Hyva\AdminFoundation\Model\Layout\DeniedPage;
use Hyva\AdminFoundation\Model\Routing\RoutePages;
use Magento\Framework\App\View;

/**
 * Runs the current action's page hooks on App\View::loadLayout and renderLayout (see PageHooksInterface). Magento's
 * access denied page for the action runs none: the route was prepared before Magento checked the controller's ACL.
 */
class ViewHooks
{
    public function __construct(private readonly RoutePages $pages)
    {
    }

    public function beforeLoadLayout(
        View $view,
        $handles = null,
        $generateBlocks = true,
        $generateXml = true,
        $addActionHandles = true
    ): ?array {
        $changed = null;
        if (DeniedPage::is($handles)) {
            return $changed;
        }
        foreach ($this->pages->for('beforeLoadLayout', $view) as $page) {
            $args = [$handles, $generateBlocks, $generateXml, $addActionHandles];
            $result = $page->beforeLoadLayout($view, ...$args);
            if (is_array($result)) {
                [$handles, $generateBlocks, $generateXml, $addActionHandles] = $changed = $result + $args;
            }
        }

        return $changed;
    }

    public function afterLoadLayout(
        View $view,
        $result,
        $handles = null,
        $generateBlocks = true,
        $generateXml = true,
        $addActionHandles = true
    ) {
        if (DeniedPage::is($handles)) {
            return $result;
        }
        foreach ($this->pages->for('afterLoadLayout', $view) as $page) {
            $result = $page->afterLoadLayout($view, $result, $handles, $generateBlocks, $generateXml, $addActionHandles);
        }

        return $result;
    }

    public function beforeRenderLayout(View $view, $output = ''): ?array
    {
        $changed = null;
        if (DeniedPage::is($view->getLayout()->getUpdate())) {
            return $changed;
        }
        foreach ($this->pages->for('beforeRenderLayout', $view) as $page) {
            $result = $page->beforeRenderLayout($view, $output);
            if (is_array($result)) {
                [$output] = $changed = $result + [$output];
            }
        }

        return $changed;
    }

    public function aroundRenderLayout(View $view, callable $proceed, $output = '')
    {
        if (DeniedPage::is($view->getLayout()->getUpdate())) {
            return $proceed($output);
        }
        $next = $proceed;
        foreach (array_reverse($this->pages->for('aroundRenderLayout', $view)) as $page) {
            $next = static fn ($output = '') => $page->aroundRenderLayout($view, $next, $output);
        }

        return $next($output);
    }
}
