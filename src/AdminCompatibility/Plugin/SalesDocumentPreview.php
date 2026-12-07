<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\Sales\DocumentDraft;
use Hyva\AdminCompatibility\Model\Sales\DocumentFormDraft;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Block\Adminhtml\Order\Creditmemo\Create\Items as CreditmemoItems;
use Magento\Sales\Block\Adminhtml\Order\Invoice\Create\Items as InvoiceItems;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\UpdateQty as UpdateCreditmemo;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\UpdateQty as UpdateInvoice;
use Psr\Log\LoggerInterface;

class SalesDocumentPreview
{
    private const RESOURCES = [
        'sales_order_creditmemo_updateqty' => UpdateCreditmemo::ADMIN_RESOURCE,
        'sales_order_invoice_updateqty' => UpdateInvoice::ADMIN_RESOURCE,
    ];

    public function __construct(
        private readonly Http $request,
        private readonly Response $response,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly DocumentDraft $draft,
        private readonly DocumentFormDraft $formDraft,
        private readonly Json $json,
        private readonly LoggerInterface $logger
    ) {
    }

    public function aroundToHtml(InvoiceItems|CreditmemoItems $block, callable $proceed): string
    {
        $resource = self::RESOURCES[strtolower($this->request->getFullActionName())] ?? null;
        if (!$resource || !$this->request->isPost() || $this->request->getHeader('X-Hyva-Admin-Document') !== 'preview') {
            return $proceed();
        }

        $this->response->setHeader('Content-Type', 'application/json', true);
        if (!$this->authorization->isAllowed($resource) || !$this->formKey->validate($this->request)) {
            $this->response->setHttpResponseCode(403);
            return $this->json->serialize(['error' => true, 'message' => (string) __('Reload the form before trying again.')]);
        }

        try {
            // Update totals keeps the choices made in the controls of other modules, as a retried form does.
            $post = $this->request->getPost('creditmemo');
            $preview = $this->draft->amounts(
                $block,
                $block instanceof CreditmemoItems && is_array($post) ? $this->formDraft->controlState($post) : null
            );
            if ($preview !== null) {
                return $this->json->serialize($preview);
            }
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento sales document preview.', ['exception' => $error]);
        }

        return $this->json->serialize(['error' => true, 'message' => (string) __('Could not update the document totals.')]);
    }
}
