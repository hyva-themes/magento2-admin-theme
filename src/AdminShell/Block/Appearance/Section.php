<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Appearance;

use Magento\Framework\View\Element\Template;

/**
 * A titled group inside an Appearance tab: `title`, optional `hint` and `sort_order` arguments. Its children
 * (Setting blocks or any template) render below the title in sort order. Set a `template` to draw the controls
 * yourself; the default one renders the title, the hint and the children.
 */
class Section extends Template
{
    use SortedChildren;

    protected $_template = 'Hyva_AdminShell::admin/appearance/section.phtml';

    public function getTitle(): string
    {
        return (string) $this->getData('title');
    }

    public function getHint(): string
    {
        return (string) $this->getData('hint');
    }

    public function getSectionId(): string
    {
        return 'hyva-admin-appearance-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) $this->getNameInLayout())), '-');
    }
}
