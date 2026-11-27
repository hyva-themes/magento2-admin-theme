<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Result\Layout;
use Magento\ImportExport\Controller\Adminhtml\Export;
use Magento\ImportExport\Controller\Adminhtml\Import;

class RenderTransferResult
{
    public function __construct(
        private readonly Http $request,
        private readonly AuthorizationInterface $authorization,
        private readonly ExportFilters $export,
        private readonly ImportResult $import
    ) {
    }

    public function aroundRenderResult(Layout $result, callable $proceed, ResponseInterface $response): Layout
    {
        if (!$response instanceof HttpInterface || !$this->request->isPost() || !$this->request->isXmlHttpRequest()) {
            return $proceed($response);
        }
        $action = strtolower($this->request->getFullActionName());
        if ($action === 'adminhtml_export_getfilter' && $this->request->getHeader('X-Hyva-Admin-Export') === 'attributes'
            && $this->authorization->isAllowed(Export::ADMIN_RESOURCE)
        ) {
            $this->export->render($result, $this->request->getParam('entity'))->renderResult($response);
            return $result;
        }
        if (in_array($action, ['adminhtml_import_validate', 'adminhtml_import_start'], true)
            && $this->request->getHeader('X-Hyva-Admin-Import') === 'result' && $this->authorization->isAllowed(Import::ADMIN_RESOURCE)
        ) {
            $this->import->render($result, $action === 'adminhtml_import_validate', $this->request)->renderResult($response);
            return $result;
        }

        return $proceed($response);
    }
}
