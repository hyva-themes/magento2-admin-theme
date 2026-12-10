<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\App\Route\Config;

/**
 * While Hyvä Admin is switched off in configuration, its admin front names resolve to no module, so Magento's router
 * answers them like any unknown admin URL. Modules register their front names in the frontNames argument.
 */
class GuardRoutes
{
    /** @param string[] $frontNames */
    public function __construct(
        private readonly CurrentTheme $currentTheme,
        private readonly array $frontNames = []
    ) {
    }

    public function afterGetModulesByFrontName(Config $subject, mixed $modules, mixed $frontName = null): mixed
    {
        return $modules && in_array($frontName, $this->frontNames, true) && !$this->currentTheme->isSwitchedOn()
            ? []
            : $modules;
    }
}
