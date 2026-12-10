<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Framework\View\Design\Theme\FileInterface;
use Magento\Theme\Model\Theme\Customization\File\CustomCss;
use Magento\Theme\Model\Theme\File;

class ThemeCustomCssFilename
{
    public function __construct(private readonly CurrentTheme $currentTheme)
    {
    }

    public function afterCreate(CustomCss $subject, FileInterface $file): FileInterface
    {
        if ($this->currentTheme->isSwitchedOn() && $file instanceof File && !$file->getData('file_name') && !$file->getData('file_path')) {
            $file->setFileName(CustomCss::FILE_NAME);
        }

        return $file;
    }
}
