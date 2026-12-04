<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Model\Attention;

/**
 * Supplies Needs attention items. Register implementations on {@see ItemPool} in `etc/adminhtml/di.xml`.
 *
 * getItems() runs on every admin page, so keep it cheap: return nothing when there is nothing to fix.
 * The pool applies the items' and actions' ACL resources and dismissals; providers need not.
 */
interface ProviderInterface
{
    /**
     * @return Item[]
     */
    public function getItems(): array;
}
