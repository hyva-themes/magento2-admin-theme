<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminFoundation\Service\CurrentTheme;
use Magento\Ui\Component\Bookmark;

class CurrentBookmarkState
{
    public function __construct(private readonly CurrentTheme $currentTheme)
    {
    }

    public function afterPrepare(Bookmark $bookmark): void
    {
        $config = $bookmark->getConfiguration();
        $active = $config['activeIndex'] ?? null;
        if (!$this->currentTheme->isEnabled()
            || ($config['component'] ?? null) !== 'Magento_Ui/js/grid/controls/bookmarks/bookmarks'
            || isset($config[UiBookmarks::CURRENT]) || !is_string($active)
            || !is_array($config['views'][$active]['data'] ?? null)
        ) {
            return;
        }

        // A native view can be saved before Magento has created a working bookmark.
        $config[UiBookmarks::CURRENT] = $config['views'][$active]['data'];
        $bookmark->setData('config', $config);
        $bookmark->getContext()->addComponentDefinition($bookmark->getComponentName(), $config);
    }
}
