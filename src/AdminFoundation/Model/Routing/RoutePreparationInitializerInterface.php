<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Routing;

/**
 * Sets up what Magento sets up for an admin before the action runs, so a native page prepares its record as the
 * original page would load it.
 *
 * Routes are prepared when the admin design is chosen, before controller_action_predispatch. A module that applies an
 * admin's restrictions there (Adobe Commerce's website permissions lock a product's attributes as it loads) registers
 * an initializer with Hyva\AdminFoundation\Plugin\SelectTheme's routeInitializers argument. It runs once per request,
 * only when a native route is about to be prepared, and must be safe to repeat when Magento's own observer runs.
 */
interface RoutePreparationInitializerInterface
{
    public function beforeRoutePreparation(): void;
}
