<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Ui\Component\Bookmark;

class CurrentBookmarkState
{
    public function afterPrepare(Bookmark $bookmark): void
    {
        $config = $bookmark->getConfiguration();
        if (($config['component'] ?? null) !== 'Magento_Ui/js/grid/controls/bookmarks/bookmarks') {
            return;
        }
        $context = $bookmark->getContext();
        $requested = $context->getRequestParam(UiBookmarks::VIEW);
        $legacy = in_array($context->getRequestParam(SelectTheme::LEGACY_PARAM), ['1', 1], true);
        if ($legacy && is_string($requested) && $requested !== UiBookmarks::CURRENT
            && ($requested === UiBookmarks::DEFAULT || is_array($config['views'][$requested]['data'] ?? null))
        ) {
            $config['activeIndex'] = $requested;
            $config[UiBookmarks::CURRENT] = $config['views'][$requested]['data'] ?? [];
        } else {
            // The original grid normally creates its working state before the first view is saved.
            $active = $config['activeIndex'] ?? null;
            if (isset($config[UiBookmarks::CURRENT]) || !is_string($active)
                || !is_array($config['views'][$active]['data'] ?? null)
            ) {
                return;
            }
            $config[UiBookmarks::CURRENT] = $config['views'][$active]['data'];
        }

        $bookmark->setData('config', $config);
        $context->addComponentDefinition($bookmark->getComponentName(), $config);
    }
}
