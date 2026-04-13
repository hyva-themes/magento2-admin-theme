<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Observer;

use Hyva\AdminThemeNext\Service\CurrentTheme;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Layout\Element as LayoutElement;

class AddLayoutHandleUpdates implements ObserverInterface
{
    private CurrentTheme $currentTheme;
    private RequestInterface $request;

    public function __construct(CurrentTheme $currentTheme, RequestInterface $request)
    {
        $this->currentTheme = $currentTheme;
        $this->request = $request;
    }

    public function execute(Observer $observer): void
    {
        if ($this->request->getFullActionName() === 'hyva_admin_next_editor_index') {
            return;
        }

        if (!$this->currentTheme->isHyvaAdminTheme()) {
            return;
        }

        /**
 * @var LayoutElement $layoutXml
*/
        $layoutXml = $observer->getData('layoutXml');
        foreach ($layoutXml->xpath('/layouts/handle/update') as $update) {
            $hyvaUpdate = clone $update;
            $hyvaUpdate->setAttribute('handle', 'hyva_' . $update->getAttribute('handle'));
            $update->getParent()->appendChild($hyvaUpdate);
        }
    }
}
