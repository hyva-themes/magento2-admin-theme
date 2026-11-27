<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Model\View\Result\Page;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Set\Main\Formset;
use Magento\Catalog\Block\Adminhtml\Product\Attribute\Set\Toolbar\Add as Toolbar;
use Magento\Catalog\Controller\Adminhtml\Product\Set\Add;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Interception\InterceptorInterface;

class SkipAttributeSetToolbar
{
    public function __construct(
        private readonly RedirectFactory $redirects,
        private readonly OriginalPage $original
    ) {
    }

    public function afterExecute(Add $controller, ResultInterface $result): ResultInterface
    {
        if (!$result instanceof Page) {
            return $result;
        }
        $layout = $result->getLayout();
        if (!$layout->getBlock('hyva.admin.attribute.set.create')) {
            return $result;
        }

        $blocks = array_values(array_filter(
            $layout->getChildBlocks('content'),
            static fn ($block) => $block instanceof Toolbar
        ));
        if (count($blocks) !== 1) {
            return $this->redirects->create()->setUrl($this->original->getUrl());
        }
        $block = $blocks[0];
        $class = $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
        if ($class !== Toolbar::class || $block->getTemplate() !== 'Magento_Catalog::catalog/product/attribute/set/toolbar/add.phtml'
            || !$block->getChildBlock('setForm') instanceof Formset
            || count($layout->getChildNames($block->getNameInLayout())) !== 1
        ) {
            return $this->redirects->create()->setUrl($this->original->getUrl());
        }
        $layout->unsetElement($block->getNameInLayout());

        return $result;
    }
}
