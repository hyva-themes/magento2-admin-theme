<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Model\Layout\Merge;

class AddHyvaHandles
{
    public function __construct(
        private readonly Http $request,
        private readonly ResetTheme $resetTheme,
        private readonly HyvaHandles $hyvaHandles
    ) {
    }

    public function beforeLoad(Merge $subject, mixed $handles = []): void
    {
        if ($handles !== [] || in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)) {
            return;
        }

        $layoutHandles = $subject->getHandles();
        if (!$this->resetTheme->matches($subject->getTheme(), SelectTheme::SHELL_THEME)
            && !in_array(HyvaHandles::COMPATIBILITY_SHELL, $layoutHandles, true)
        ) {
            return;
        }

        $subject->addHandle($this->hyvaHandles->for($layoutHandles, strtolower($this->request->getFullActionName())));
    }
}
