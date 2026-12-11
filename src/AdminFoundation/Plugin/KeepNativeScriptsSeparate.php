<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Magento\Framework\App\Area;
use Magento\Framework\View\Asset\ConfigInterface;
use Magento\Framework\View\DesignInterface;

/**
 * Hyvä Admin pages load small external scripts that find their siblings from their own URL
 * (document.currentScript.src). Merged into _cache/merged/<hash>.js those URLs 404, so native pages
 * keep each script separate. Original Magento pages and the storefront keep the merchant's setting.
 */
class KeepNativeScriptsSeparate
{
    public function __construct(
        private readonly DesignInterface $design,
        private readonly ResetTheme $resetTheme
    ) {
    }

    public function afterIsMergeJsFiles(ConfigInterface $subject, mixed $result): mixed
    {
        return $result && $this->isNativePage() ? false : $result;
    }

    private function isNativePage(): bool
    {
        // SelectTheme only selects the shell theme while Hyvä Admin is switched on for the request.
        return $this->design->getArea() === Area::AREA_ADMINHTML
            && $this->resetTheme->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME);
    }
}
