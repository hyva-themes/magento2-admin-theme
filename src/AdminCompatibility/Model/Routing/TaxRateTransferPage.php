<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Routing;

use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\Result\Page;
use Magento\TaxImportExport\Block\Adminhtml\Rate\ImportExport;
use Magento\TaxImportExport\Block\Adminhtml\Rate\ImportExportHeader;
use Magento\TaxImportExport\Controller\Adminhtml\Rate\ImportExport as Transfer;

class TaxRateTransferPage implements ThemeRouteCapabilityInterface
{
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly RedirectFactory $redirects,
        private readonly OriginalPage $original
    ) {
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        return $request instanceof Http && $request->isGet() && !$request->getParam('ajax')
            && $this->authorization->isAllowed(Transfer::ADMIN_RESOURCE);
    }

    public function afterExecute(Transfer $controller, $result)
    {
        if (!$result instanceof Page) {
            return $result;
        }

        $layout = $result->getLayout();
        $form = $layout->getBlock('hyva.admin.tax.rate.transfer');
        if (!$form) {
            return $result;
        }

        $templates = [
            ImportExport::class => 'Magento_TaxImportExport::importExport.phtml',
            ImportExportHeader::class => 'Magento_TaxImportExport::importExportHeader.phtml',
        ];
        $stock = [];
        foreach ($layout->getChildBlocks('content') as $block) {
            $class = $block instanceof InterceptorInterface ? get_parent_class($block) : $block::class;
            if (!isset($templates[$class])) {
                continue;
            }
            if (isset($stock[$class]) || $block->getTemplate() !== $templates[$class]
                || $layout->getChildNames($block->getNameInLayout())
                || ($block instanceof ImportExport && !$block->getUseContainer())
            ) {
                return $this->redirects->create()->setUrl($this->original->getUrl());
            }
            $stock[$class] = $block;
        }
        if (count($stock) !== count($templates)) {
            return $this->redirects->create()->setUrl($this->original->getUrl());
        }

        $form->setData('is_readonly', $stock[ImportExport::class]->getIsReadonly());
        foreach ($stock as $block) {
            $layout->unsetElement($block->getNameInLayout());
        }

        return $result;
    }
}
