<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\RouteRegistry;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Model\Layout\Merge;

class AddHyvaHandles
{
    public function __construct(
        private readonly Http $request,
        private readonly ResetTheme $resetTheme,
        private readonly HyvaHandles $hyvaHandles,
        private readonly RouteRegistry $routes
    ) {
    }

    public function beforeLoad(Merge $subject, mixed $handles = []): void
    {
        if ($handles !== [] || in_array($this->request->getParam(SelectTheme::LEGACY_PARAM), ['1', 1], true)) {
            return;
        }

        $layoutHandles = $subject->getHandles();
        $native = $this->resetTheme->matches($subject->getTheme(), SelectTheme::SHELL_THEME);
        if (!$native && !in_array(HyvaHandles::COMPATIBILITY_SHELL, $layoutHandles, true)) {
            return;
        }

        $action = strtolower($this->request->getFullActionName());
        $replacement = $this->routes->replacementLayout($action);
        if ($native && $replacement && in_array($replacement, $layoutHandles, true)
            && in_array($action, $layoutHandles, true) && in_array('default', $layoutHandles, true)
        ) {
            foreach (array_diff($layoutHandles, ['default']) as $handle) {
                $subject->removeHandle($handle);
            }
            $subject->addHandle(['hyva_default', 'hyva_admin_replacement_content', $replacement]);
        }
        $subject->addHandle($this->hyvaHandles->for($layoutHandles, $action));
    }
}
