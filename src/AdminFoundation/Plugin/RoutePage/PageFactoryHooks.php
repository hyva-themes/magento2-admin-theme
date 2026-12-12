<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin\RoutePage;

use Hyva\AdminFoundation\Model\Routing\RoutePages;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

/**
 * Runs the current action's page hooks on PageFactory::create (see PageHooksInterface).
 */
class PageFactoryHooks
{
    public function __construct(private readonly RoutePages $pages)
    {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        $changed = null;
        foreach ($this->pages->for('beforeCreate', $factory) as $page) {
            $result = $page->beforeCreate($factory, $isView, $arguments);
            if (is_array($result)) {
                [$isView, $arguments] = $changed = $result + [$isView, $arguments];
            }
        }

        return $changed;
    }

    public function afterCreate(PageFactory $factory, Page $result, $isView = false, array $arguments = []): Page
    {
        foreach ($this->pages->for('afterCreate', $factory) as $page) {
            $result = $page->afterCreate($factory, $result, $isView, $arguments);
        }

        return $result;
    }
}
