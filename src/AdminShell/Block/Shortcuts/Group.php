<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminShell\Block\Shortcuts;

use Hyva\AdminShell\Block\Appearance\SortedChildren;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * A titled group in the Keyboard shortcuts dialog: a child of `hyva.admin.shortcuts` with `label`, an optional `id`
 * and `sort_order`. Its Shortcut children are listed in sort order.
 */
class Group extends AbstractBlock
{
    use SortedChildren;

    public function getGroupId(): string
    {
        $id = (string) ($this->getData('id') ?: $this->getNameInLayout());

        return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($id)), '-');
    }

    public function getLabel(): string
    {
        return trim((string) $this->getData('label'));
    }

    /**
     * @return Shortcut[]
     */
    public function getShortcuts(): array
    {
        /** @var Shortcut[] $shortcuts */
        $shortcuts = $this->getSortedChildren(Shortcut::class);

        return $shortcuts;
    }

    protected function _toHtml(): string
    {
        return '';
    }
}
