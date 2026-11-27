<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Model\Layout;

use Magento\Framework\View\Design\ThemeInterface;

final class ResetTheme
{
    public const PATH = 'adminhtml/Hyva/admin-reset';

    public function matches(ThemeInterface $theme, string $path = self::PATH): bool
    {
        do {
            if ($theme->getFullPath() === $path) {
                return true;
            }
            $theme = $theme->getParentTheme();
        } while ($theme instanceof ThemeInterface);

        return false;
    }
}
