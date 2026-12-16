<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminHyvaGrid\Plugin;

use Hyva\AdminHyvaGrid\Model\NativeGridPages;
use Magento\Framework\View\Model\Layout\Merge;

/**
 * Supplies the layout of a discovered upstream grid page through the hook Magento uses for layout updates stored
 * outside layout files. The update only depends on the handle, so Magento's merged layout cache stays correct.
 */
class NativeGridPageLayout
{
    public function __construct(private readonly NativeGridPages $pages)
    {
    }

    /**
     * @param Merge $subject
     * @param string|null $result
     * @param string $handle
     * @return string|null
     */
    public function afterGetDbUpdateString(Merge $subject, $result, $handle)
    {
        if (!is_string($handle) || !str_starts_with($handle, NativeGridPages::PAGE_HANDLE_PREFIX)) {
            return $result;
        }
        $layout = $this->pages->layout($handle, $subject->getTheme());
        return $layout === null ? $result : $result . $layout;
    }
}
