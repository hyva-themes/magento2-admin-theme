<?php
/**
 * Hyva Themes - https://hyva.io
 * Copyright (c) Hyva Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminThemeNext\Framework\View\Element;

use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Psr\Log\LoggerInterface;

/**
 * UiComponentFactory subclass that gracefully handles child component creation failures.
 *
 * When creating UI components programmatically (e.g. for Alpine.js form/grid rendering),
 * some child components like HtmlContent may fail because they require the layout rendering
 * context that isn't available outside the standard Magento UI component flow.
 *
 * This factory catches those failures and returns null for the failing child, allowing
 * the rest of the component tree to be created successfully. The parent factory's
 * array_filter() already handles null children.
 *
 * Injected exclusively into `ComponentResolver` — it is no longer a global preference,
 * so Magento's standard render paths (AJAX `/mui/index/render`, etc.) keep the stock
 * factory and its standard error semantics. Tolerance applies only inside Hyvä's
 * resolver pipeline, which is the only place that needs it.
 */
class TolerantUiComponentFactory extends UiComponentFactory
{
    private ?LoggerInterface $hyvaLogger = null;

    private function getHyvaLogger(): LoggerInterface
    {
        if ($this->hyvaLogger === null) {
            $this->hyvaLogger = $this->objectManager->get(LoggerInterface::class);
        }
        return $this->hyvaLogger;
    }

    protected function createChildComponent(
        array &$bundleComponents,
        ContextInterface $renderContext,
        $identifier,
        array $arguments = []
    ) {
        try {
            return parent::createChildComponent($bundleComponents, $renderContext, $identifier, $arguments);
        } catch (\Throwable $e) {
            $this->getHyvaLogger()->debug(
                'Hyva: skipping UI component child that failed to create: ' . $identifier,
                ['exception' => $e->getMessage()]
            );
            return null;
        }
    }
}
