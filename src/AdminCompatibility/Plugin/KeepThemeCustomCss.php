<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\View\Design\Theme\FileInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Theme\Model\Theme\Customization\File\CustomCss;
use Magento\Theme\Model\Theme\SingleFile;

/**
 * The theme save never writes custom CSS: the CSS tab is removed, and a posted value would reach the storefront
 * unchecked. An existing custom.css stays as it is; Magento's save would delete it, as the field is never posted.
 */
class KeepThemeCustomCss
{
    public function __construct(private readonly CustomCss $customCss)
    {
    }

    public function aroundUpdate(SingleFile $subject, callable $proceed, ThemeInterface $theme, mixed $content): FileInterface
    {
        $files = $theme->getCustomization()->getFilesByType(CustomCss::TYPE);

        return reset($files) ?: $this->customCss->create();
    }
}
