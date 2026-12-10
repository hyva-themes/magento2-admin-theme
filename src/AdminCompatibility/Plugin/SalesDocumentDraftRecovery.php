<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\RedirectTarget;
use Hyva\AdminCompatibility\Model\Sales\DocumentFormDraft;
use Hyva\AdminCompatibility\Model\Sales\ShipmentSourcePage;
use Magento\Backend\Model\Session;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Registry;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\NewAction;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\Save as SaveCreditmemo;
use Magento\Sales\Controller\Adminhtml\Order\CreditmemoLoader;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\Save as SaveInvoice;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\Model\ResourceModel\Order\Invoice as InvoiceResource;
use Magento\Sales\Model\ResourceModel\Order\Shipment as ShipmentResource;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\Save as SaveShipment;
use Magento\Shipping\Model\Shipping\LabelGenerator;

class SalesDocumentDraftRecovery
{
    private bool $labelAttempted = false;

    public function __construct(
        private readonly DocumentFormDraft $drafts,
        private readonly Http $request,
        private readonly Session $session,
        private readonly AuthorizationInterface $authorization,
        private readonly Validator $formKey,
        private readonly Registry $registry,
        private readonly InvoiceResource $invoices,
        private readonly ShipmentResource $shipments,
        private readonly JsonFactory $json
    ) {
    }

    public function afterExecute(SaveCreditmemo|SaveInvoice|SaveShipment $action, mixed $result): mixed
    {
        $type = match (true) {
            $action instanceof SaveInvoice => 'invoice',
            $action instanceof SaveShipment => 'shipment',
            default => 'creditmemo',
        };
        if (!$result instanceof Redirect || ($entry = $this->nativeEntry($type, $action::ADMIN_RESOURCE)) === null) {
            return $result;
        }
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Keep the original encoded URI components for the redirect check.
        $path = (string) parse_url(RedirectTarget::url($result), PHP_URL_PATH);
        if (preg_match('~/sales/order/view(?:/|$)~i', $path)) {
            $this->drafts->clear($type, $entry);
            return $result;
        }
        $route = $type === 'shipment' ? 'adminhtml/order_shipment/new' : 'sales/order_' . $type . '/new';
        $retryPath = $type === 'shipment' ? 'order_shipment/new' : $route;
        if ($type === 'shipment' && preg_match('~/inventoryshipping/sourceselection/index(?:/|$)~i', $path)) {
            $route = ShipmentSourcePage::ROUTE;
            $retryPath = $route;
        }
        $post = $this->request->getPostValue($type);
        if (!preg_match('~/' . $retryPath . '(?:/|$)~i', $path) || !is_array($post)) {
            return $result;
        }
        $label = !empty($post['create_shipping_label']);
        if ($label && ($type !== 'shipment' || $post['create_shipping_label'] !== '1'
            || $this->labelAttempted || !$this->request->isAjax())
        ) {
            return $result;
        }
        if ($label && !$this->matchesLabelDraft($entry)) {
            return $result;
        }
        if ($type === 'creditmemo') {
            if ($post !== $this->session->getFormData()) {
                return $result;
            }
        } elseif ($this->documentMayBeSaved($type)) {
            return $result;
        }
        $tracks = $type === 'creditmemo' ? [] : $this->request->getPostValue('tracking', []);
        $source = $type === 'shipment' ? $this->request->getPostValue('sourceCode') : null;
        $packages = $label ? $this->request->getPostValue('packages', []) : [];
        $token = $this->drafts->remember(
            $type,
            $entry,
            $post,
            is_array($tracks) ? $tracks : [],
            is_string($source) && $source !== '' ? $source : null,
            is_array($packages) ? $packages : []
        );
        if ($type === 'creditmemo') {
            $this->session->getFormData(true);
        }
        if (!empty($post['comment_text']) && $this->session->getCommentText() === $post['comment_text']) {
            $this->session->getCommentText(true);
        }
        $result->setPath($route, $entry + ['_query' => [DocumentFormDraft::retryParam($type) => $token]]);

        return $label ? $this->json->create()->setHeader('Cache-Control', 'private, no-store', true)
            ->setData(['retryUrl' => RedirectTarget::url($result)]) : $result;
    }

    public function beforeCreate(LabelGenerator $subject, Shipment $shipment, RequestInterface $request): void
    {
        $this->labelAttempted = true;
        if ($request === $this->request && $this->request->getFullActionName() === 'adminhtml_order_shipment_save'
            && ($entry = $this->nativeEntry('shipment', SaveShipment::ADMIN_RESOURCE)) !== null
            && (int) $shipment->getOrderId() === $entry['order_id']
        ) {
            if (!$this->matchesLabelDraft($entry)) {
                throw new LocalizedException(__('This shipment draft has changed. Reload the order before creating a label.'));
            }
            $this->drafts->clear('shipment', $entry);
        }
    }

    private function matchesLabelDraft(array $entry): bool
    {
        $token = $this->request->getPostValue(DocumentFormDraft::retryParam('shipment'));
        return $token === null || $this->drafts->get('shipment', $entry, $token) !== null;
    }

    private function nativeEntry(string $type, string $resource): ?array
    {
        return $this->request->isPost() && $this->request->getPostValue(DocumentFormDraft::formField($type)) === '1'
            && $this->authorization->isAllowed($resource) && $this->formKey->validate($this->request)
            ? $this->drafts->entry($this->request, $type) : null;
    }

    private function documentMayBeSaved(string $type): bool
    {
        $document = $this->registry->registry('current_' . $type);
        if ((!$document instanceof Invoice && !$document instanceof Shipment) || !$document->getId()) {
            return false;
        }

        try {
            $resource = $type === 'shipment' ? $this->shipments : $this->invoices;
            $connection = $resource->getConnection();
            $field = $resource->getIdFieldName();
            return (bool) $connection->fetchOne($connection->select()
                ->from($resource->getMainTable(), $field)->where($field . ' = ?', $document->getId()));
        } catch (\Exception) {
            return true;
        }
    }

    public function beforeLoad(CreditmemoLoader $loader): void
    {
        if ($this->request->getFullActionName() !== 'sales_order_creditmemo_new' || $loader->getCreditmemo()
            || !$this->authorization->isAllowed(NewAction::ADMIN_RESOURCE)
            || (int) $loader->getOrderId() !== (int) $this->request->getParam('order_id')
            || (int) $loader->getInvoiceId() !== (int) $this->request->getParam('invoice_id')
        ) {
            return;
        }
        $draft = $this->drafts->forRequest($this->request, 'creditmemo');
        if ($draft) {
            $loader->setCreditmemo(['items' => $draft['items']]);
            if (!empty($draft['flags'])) {
                $this->request->setParam('hyva_admin_creditmemo_draft_flags', new DataObject($draft['flags']));
            }
        }
    }
}
