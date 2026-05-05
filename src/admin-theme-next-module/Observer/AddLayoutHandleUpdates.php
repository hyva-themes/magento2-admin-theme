<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Observer;

use Hyva\AdminThemeNext\Service\LayoutHandlePrefixer;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Layout\Element as LayoutElement;

class AddLayoutHandleUpdates implements ObserverInterface
{
    public function __construct(private readonly LayoutHandlePrefixer $prefixer)
    {
    }

    public function execute(Observer $observer): void
    {
        if (!$this->prefixer->shouldPrefix()) {
            return;
        }

        /** @var LayoutElement $layoutXml */
        $layoutXml = $observer->getData('layoutXml');
        $this->prefixer->prefixXmlUpdates($layoutXml);
    }
}
