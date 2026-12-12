<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Routing\AdminGwsRole;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Backend\Block\Store\Switcher;

/**
 * A native page reads Magento's store switcher block without printing it, so it asks whether the switcher offers the
 * default scope ("All Store Views", "Default Config") before Adobe Commerce's website permissions answer: they take
 * the option away for a limited role only when the block is printed. This gives the same answer up front, on pages
 * the Hyvä Admin theme renders. Nothing changes where the role is not limited or Magento_AdminGws is missing.
 */
class StoreSwitcherDefaultOption
{
    public function __construct(
        private readonly AdminGwsRole $role,
        private readonly CurrentTheme $currentTheme
    ) {
    }

    /**
     * @param Switcher $subject
     * @param mixed $result
     * @param mixed $hasDefaultOption Set when the call changes the option rather than reads it.
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterHasDefaultOption(Switcher $subject, $result, $hasDefaultOption = null)
    {
        if ($hasDefaultOption !== null || !$result || !$this->currentTheme->isHyva() || !$this->role->isRestricted()) {
            return $result;
        }

        return false;
    }
}
