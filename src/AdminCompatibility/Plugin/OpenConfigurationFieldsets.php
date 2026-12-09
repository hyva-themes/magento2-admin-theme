<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Routing\ConfigurationPage;
use Hyva\AdminCompatibility\Model\Routing\LegacyFrame;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Model\Auth\Session;
use Magento\Config\Block\System\Config\Form\Fieldset;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Data\Form\Element\AbstractElement;

class OpenConfigurationFieldsets
{
    public function __construct(
        private readonly Http $request,
        private readonly Session $authSession,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    public function beforeRender(Fieldset $subject, AbstractElement $element): void
    {
        if ($this->request->getFullActionName() !== ConfigurationPage::EDIT_ACTION
            || !LegacyFrame::isRequested($this->request)
            || !$this->currentTheme->isSwitchedOn()
        ) {
            return;
        }

        $user = $this->authSession->getUser();
        if (!in_array($subject::class, [Fieldset::class, Fieldset::class . '\\Interceptor'], true)
            || !$user?->getId()
            || !empty($element->getGroup()['depends']['fields'])
        ) {
            return;
        }

        $states = $user->getExtra()['configState'] ?? [];
        if (!array_key_exists($element->getId(), (array) $states)) {
            $element->setExpanded(true);
        }
    }
}
