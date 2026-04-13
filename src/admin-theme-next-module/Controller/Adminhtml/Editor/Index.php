<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes 2020-present. All rights reserved.
 * This product is licensed per Magento install
 * See https://hyva.io/license
 */
declare(strict_types=1);

namespace Hyva\AdminThemeNext\Controller\Adminhtml\Editor;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    private PageFactory $resultPageFactory;
    private DesignInterface $design;

    public function __construct(
        Context $context,
        PageFactory $resultPageFactory,
        DesignInterface $design
    ) {
        parent::__construct($context);
        $this->resultPageFactory = $resultPageFactory;
        $this->design = $design;
    }

    public function execute()
    {
        $this->design->setDesignTheme('Magento/backend', 'adminhtml');

        $resultPage = $this->resultPageFactory->create();
        $resultPage->getConfig()->getTitle()->prepend((string) __('Editor'));

        return $resultPage;
    }
}
