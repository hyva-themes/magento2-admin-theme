<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\Admin\Observer;

use Hyva\Admin\Service\CurrentTheme;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Layout;

class AddLayoutHandles implements ObserverInterface
{
    private CurrentTheme $currentTheme;

    public function __construct(CurrentTheme $currentTheme)
    {
        $this->currentTheme = $currentTheme;
    }

    public function execute(Observer $observer): void
    {
        if (!$this->currentTheme->isHyvaAdminTheme()) {
            return;
        }

        /** @var Layout $layout */
        $layout = $observer->getData('layout');
        foreach ($layout->getUpdate()->getHandles() as $handle) {
            if (strpos($handle, 'hyva_') !== 0) {
                $layout->getUpdate()->addHandle("hyva_{$handle}");
            }
        }
    }
}

