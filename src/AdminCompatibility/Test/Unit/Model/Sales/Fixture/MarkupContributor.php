<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Test\Unit\Model\Sales\Fixture;

/**
 * A toolbar Container that also prints markup of its own, so it is not a pure button contributor.
 */
class MarkupContributor extends ButtonContributor
{
    /**
     * @return string
     */
    protected function _toHtml()
    {
        return '<div class="vendor-dialog"></div>';
    }
}
