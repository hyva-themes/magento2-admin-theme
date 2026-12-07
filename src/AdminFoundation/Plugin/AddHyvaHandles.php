<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminFoundation\Plugin;

use Hyva\AdminFoundation\Model\Layout\HyvaHandles;
use Hyva\AdminFoundation\Model\Layout\LayoutDeclarations;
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
        private readonly RouteRegistry $routes,
        private readonly LayoutDeclarations $declarations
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
        if ($native && in_array(HyvaHandles::REPLACEMENT_CONTENT, $layoutHandles, true)
            && in_array($action, $layoutHandles, true) && in_array('default', $layoutHandles, true)
        ) {
            foreach ($layoutHandles as $handle) {
                if ($handle === $action || ($handle !== 'default' && !str_starts_with($handle, 'hyva_'))) {
                    $subject->removeHandle($handle);
                }
            }
            $subject->addHandle(['hyva_default', 'hyva_' . $action]);
            return;
        }

        $replacement = $this->routes->replacementLayout($action);
        if ($native && $replacement && in_array($replacement, $layoutHandles, true)
            && in_array($action, $layoutHandles, true) && in_array('default', $layoutHandles, true)
        ) {
            foreach (array_diff($layoutHandles, ['default']) as $handle) {
                $subject->removeHandle($handle);
            }
            $subject->addHandle(['hyva_default', 'hyva_admin_replacement_content', $replacement]);
        }
        $overrides = $this->hyvaHandles->for($layoutHandles, $action);
        if (!$native && in_array('hyva_' . $action, $overrides, true) && preg_match('/^[a-z0-9_]+$/D', $action)) {
            // A compatibility-shell page must keep its working Magento form if native preparation failed.
            if (in_array('hyva_' . $action, $this->declarations->replacementHandles($subject), true)) {
                $overrides = array_diff($overrides, ['hyva_' . $action]);
            }
        }
        $subject->addHandle($overrides);
    }
}
