<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Magento\Framework\View\Design\ThemeInterface;
use SimpleXMLElement;

/**
 * Discovers routes whose page a module would otherwise replace with a hand-written `hyva_<action>` layout, and
 * supplies that replacement itself. Registered on `Hyva\AdminCompatibility\Plugin\DiscoverUiPage` as
 * `replacementPages`. A route with its own replacement layout keeps it. The original controller still authorises
 * the request.
 */
interface ReplacementPageInterface
{
    /**
     * Layout handles that fill `hyva.admin.content` of the native page, which loads them with
     * `hyva_admin_replacement_content` instead of the route's own layout. An empty array keeps the original page and
     * the implementation records why. Null means the route is not of this kind.
     *
     * @param string $action Full action name in lower case.
     * @param ThemeInterface $theme The admin theme the native page would use.
     * @param SimpleXMLElement $layout The merged layout of the action handle and its `hyva_` handle.
     * @return string[]|null
     */
    public function handles(string $action, ThemeInterface $theme, SimpleXMLElement $layout): ?array;
}
