<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Appearance;

use Hyva\AdminFoundation\ViewModel\Icons;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * A tab of the Appearance dialog: a child of `hyva.admin.appearance` with `label`, `icon` (an Icons name such as
 * `appearance/palette`, or `Vendor_Module::name` for the module's own svg/name.svg) and `sort_order` arguments. Its children are the tab's sections, rendered in sort order.
 */
class Tab extends AbstractBlock
{
    use SortedChildren;

    public function getTabId(): string
    {
        $id = (string) ($this->getData('id') ?: $this->getNameInLayout());

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($id)), '-');
    }

    public function getLabel(): string
    {
        return (string) $this->getData('label');
    }

    public function getIcon(): string
    {
        $icon = (string) $this->getData('icon');

        // An icon name the icon view model would reject leaves the tab without one rather than breaking the page.
        return Icons::isValidName($icon) ? $icon : '';
    }

    protected function _toHtml(): string
    {
        return $this->getSortedChildrenHtml();
    }
}
