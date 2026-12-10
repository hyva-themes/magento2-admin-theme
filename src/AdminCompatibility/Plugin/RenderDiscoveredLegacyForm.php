<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Form\DiscoveredForm;
use Hyva\AdminCompatibility\Model\Form\DiscoveredLegacyForm;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Result\Page;
use Psr\Log\LoggerInterface;

/**
 * Checks, before a discovered PHP form page renders, that the controller added nothing the native form does not show.
 *
 * A controller that adds its form container with _addContent() after loading the layout (declared under
 * LegacyFormExtensions::pages) has that container, its tabs and its toolbar buttons removed here. Any other block a
 * controller adds to the form area sends the request to the original Magento page.
 */
class RenderDiscoveredLegacyForm
{
    public function __construct(
        private readonly DiscoveredForm $form,
        private readonly OriginalPage $original,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundRenderResult(Page $page, callable $proceed, ResponseInterface $response): mixed
    {
        $prepared = $this->form->getPrepared();
        $legacy = $prepared['legacy'] ?? null;
        $layout = $page->getLayout();
        if (!is_array($legacy) || !$response instanceof HttpInterface || !$layout->getBlock(DiscoveredLegacyForm::ELEMENT)) {
            return $proceed($response);
        }
        $declared = $legacy['declared'] ?? null;
        if (is_array($declared)) {
            foreach (['content' => $declared['content'], 'left' => $declared['left'] ?? null] as $region => $class) {
                if ($class !== null && !$this->removeAdded($layout, $region, $class)) {
                    return $this->original($page, $response, 'missing ' . $class);
                }
            }
        }
        $expected = [...($legacy['content'] ?? []), DiscoveredLegacyForm::ELEMENT, ...($prepared['retained'] ?? [])];
        $unexpected = array_diff($layout->getChildNames('content'), $expected);
        if ($unexpected || ($layout->hasElement('left') && $layout->getChildNames('left'))) {
            return $this->original($page, $response, implode(', ', [...$unexpected, ...($layout->hasElement('left') ? $layout->getChildNames('left') : [])]));
        }

        return $proceed($response);
    }

    private function removeAdded(LayoutInterface $layout, string $region, string $class): bool
    {
        if (!$layout->hasElement($region)) {
            return false;
        }
        foreach ($layout->getChildNames($region) as $name) {
            $block = $layout->getBlock($name);
            $type = $block instanceof InterceptorInterface ? get_parent_class($block) : ($block ? $block::class : '');
            if ($type !== $class) {
                continue;
            }
            foreach ($layout->getAllBlocks() as $button) {
                if ($button instanceof ToolbarButton && $button->getContext() === $block) {
                    $layout->unsetElement($button->getNameInLayout());
                }
            }
            $layout->unsetElement($name);
            return true;
        }
        return false;
    }

    private function original(Page $page, HttpInterface $response, string $blocks): Page
    {
        $this->logger->debug('The controller added blocks the discovered PHP form does not show: ' . $blocks);
        $response->setRedirect($this->original->getUrl());
        return $page;
    }
}
