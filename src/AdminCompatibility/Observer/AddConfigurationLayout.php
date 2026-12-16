<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Hyva\AdminCompatibility\Model\Routing\ConfigurationPage;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Hyva\AdminFoundation\Model\Layout\DeniedPage;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\DesignInterface;

class AddConfigurationLayout implements ObserverInterface
{
    public function __construct(
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme,
        private readonly RequestInterface $request,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function execute(Observer $observer): void
    {
        if ($observer->getData('full_action_name') !== ConfigurationPage::EDIT_ACTION) {
            return;
        }

        $update = $observer->getData('layout')->getUpdate();
        if (DeniedPage::is($update)) {
            return;
        }
        if ($this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)) {
            $update->addHandle('hyva_admin_configuration');
        } elseif (LegacyFrame::isRequested($this->request) && $this->currentTheme->isSwitchedOn()) {
            $update->addHandle('hyva_admin_configuration_frame');
        }
    }
}
