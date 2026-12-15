<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin\RoutePage;

use Hyva\AdminFoundation\Model\Routing\RoutePages;
use Magento\Framework\Controller\ResultFactory;

/**
 * Runs the current action's page hooks on ResultFactory::create (see PageHooksInterface).
 */
class ResultFactoryHooks
{
    public function __construct(private readonly RoutePages $pages)
    {
    }

    public function beforeCreate(ResultFactory $factory, $type, array $arguments = []): ?array
    {
        $changed = null;
        foreach ($this->pages->for('beforeCreate', $factory) as $page) {
            $result = $page->beforeCreate($factory, $type, $arguments);
            if (is_array($result)) {
                [$type, $arguments] = $changed = $result + [$type, $arguments];
            }
        }

        return $changed;
    }
}
