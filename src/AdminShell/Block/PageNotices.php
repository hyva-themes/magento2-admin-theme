<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block;

use Magento\Backend\Block\Page\Notices;

class PageNotices extends Notices
{
    public function displayNoscriptNotice(): bool
    {
        return !$this->getData('demo_only') && (bool) parent::displayNoscriptNotice();
    }

    public function displayDemoNotice(): bool
    {
        return !$this->getData('noscript_only') && (bool) parent::displayDemoNotice();
    }
}
