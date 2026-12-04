<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

/**
 * Implement on a provider to run its route-less Post actions.
 *
 * By the time handle() runs, the dispatcher has checked the form key, found the item in the provider's current
 * items, and confirmed the admin has the action's ACL resource. Throw a LocalizedException to show its message.
 */
interface ActionHandlerInterface
{
    /**
     * @param array<string, scalar> $params The Post target's params, taken from the item on the server.
     */
    public function handle(Item $item, Action $action, array $params): ActionResult;
}
