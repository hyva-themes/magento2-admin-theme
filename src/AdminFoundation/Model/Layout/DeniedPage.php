<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use Magento\Framework\View\Layout\ProcessorInterface;

/**
 * Magento's access denied page keeps the requested action's full action name. A route capability prepares its page
 * before Magento checks the controller's ACL, so nothing route-specific may be added once the page is denied.
 *
 * Magento adds this handle before it loads the layout: Backend\App\AbstractAction::dispatch passes it to
 * App\View::loadLayout, which adds it before layout_load_before. Pages that deny a part of a route do the same.
 */
class DeniedPage
{
    public const HANDLE = 'adminhtml_denied';

    /**
     * Whether the given layout handles, or a layout update's handles, render Magento's access denied page.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared, stateless layout handle check.
    public static function is(mixed $handles): bool
    {
        if ($handles instanceof ProcessorInterface) {
            $handles = $handles->getHandles();
        }

        return is_array($handles) ? in_array(self::HANDLE, $handles, true) : $handles === self::HANDLE;
    }
}
