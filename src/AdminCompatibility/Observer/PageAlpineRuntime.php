<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\View\Element\Template;
use Magento\Framework\View\LayoutInterface;

/**
 * Lets a page that loads Hyvä Theme's Alpine runtime keep it as the only runtime.
 *
 * Hyvä modules for the Magento admin (for example Hyvä Commerce's category merchandiser and dashboard) add
 * `Hyva_Theme::page/js/alpinejs.phtml` to the pages they extend. When such a page keeps that block, the admin shell does
 * not load its own runtime: two Alpine runtimes on one page fail as soon as the second one starts. The shell's components
 * register on `alpine:init`, so they start with the page's runtime. Native pages that replace those extensions remove
 * the block, and keep the shell's runtime.
 */
class PageAlpineRuntime implements ObserverInterface
{
    public function __construct(
        private readonly array $runtimeTemplates = ['Hyva_Theme::page/js/alpinejs.phtml']
    ) {
    }

    public function execute(Observer $observer): void
    {
        $layout = $observer->getData('layout');
        if (!$layout instanceof LayoutInterface) {
            return;
        }
        $shell = $layout->getBlock('hyva.admin.assets');
        if (!$shell) {
            return;
        }
        foreach ($layout->getAllBlocks() as $block) {
            if ($block instanceof Template && in_array($block->getTemplate(), $this->runtimeTemplates, true)) {
                $shell->setData('alpine_runtime_on_page', true);
                return;
            }
        }
    }
}
