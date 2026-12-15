<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\PostPageCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Hyva\AdminFoundation\ViewModel\OriginalPage;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\NewAction as NewCreditmemo;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\NewAction as NewInvoice;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\NewAction as NewShipment;
use Psr\Log\LoggerInterface;

class DocumentCreatePage implements PostPageCapabilityInterface, ArgumentInterface, PageHooksInterface
{
    public const SHIPMENT = 'adminhtml_order_shipment_new';
    /** Sent by the order page's dialogs (order-actions.js): the form is printed in a dialog's shape. */
    public const DIALOG_HEADER = 'X-Hyva-Admin-Dialog';
    private const ROUTES = [
        'sales_order_invoice_new' => ['current_invoice', Invoice::class, NewInvoice::ADMIN_RESOURCE],
        'sales_order_creditmemo_new' => ['current_creditmemo', Creditmemo::class, NewCreditmemo::ADMIN_RESOURCE],
        self::SHIPMENT => ['current_shipment', Shipment::class, NewShipment::ADMIN_RESOURCE],
    ];

    private ?array $prepared = null;
    private array $retryMessages = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly LegacyLayoutFactory $layouts,
        private readonly DocumentDraft $draft,
        private readonly OriginalPage $original,
        private readonly UrlInterface $urls,
        private readonly LoggerInterface $logger,
        private readonly DocumentFormDraft $documentDrafts,
        private readonly ManagerInterface $messages,
        private readonly array $additionalTemplates = []
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        $route = self::ROUTES[strtolower($this->request->getFullActionName())] ?? null;
        if ($route && $this->registry->registry($route[0]) instanceof $route[1]) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    public function beforeLoadLayout(View $view): void
    {
        if ($this->request->getFullActionName() === self::SHIPMENT
            && $this->registry->registry('current_shipment') instanceof Shipment
        ) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
        }
    }

    public function beforeExecute(NewCreditmemo|NewInvoice|NewShipment $controller): void
    {
        $type = match (true) {
            $controller instanceof NewInvoice => 'invoice',
            $controller instanceof NewShipment => 'shipment',
            default => 'creditmemo',
        };
        if ($this->documentDrafts->forRequest($this->request, $type)) {
            $this->retryMessages = $this->messages->getMessages()->getErrors();
        }
    }

    public function beforeRenderLayout(View $view): void
    {
        if ($this->request->getFullActionName() !== self::SHIPMENT
            || !($draft = $this->documentDrafts->forRequest($this->request, 'shipment'))
        ) {
            return;
        }
        $shipment = $this->registry->registry('current_shipment');
        if ($shipment instanceof Shipment) {
            $shipment->setCommentText($draft['comment']);
        }
        $this->renderRetryMessages($view->getLayout());
    }

    public function afterExecute(NewCreditmemo|NewInvoice|NewShipment $controller, mixed $result): mixed
    {
        if ($controller instanceof NewShipment || !$result instanceof Page) {
            return $result;
        }
        if ($this->prepared === null) {
            $type = $controller instanceof NewInvoice ? 'invoice' : 'creditmemo';
            $draft = $this->documentDrafts->forRequest($this->request, $type);
            $entity = $draft ? $this->registry->registry('current_' . $type) : null;
            if ($entity instanceof Invoice || $entity instanceof Creditmemo) {
                $entity->setCommentText($draft['comment']);
            }
        } elseif ($this->retryMessages) {
            $this->renderRetryMessages($result->getLayout());
        }

        return $result;
    }

    private function renderRetryMessages(LayoutInterface $layout): void
    {
        if (!$layout->getBlock('hyva.admin.sales.document.create')) {
            return;
        }
        $layout->initMessages();
        $block = $layout->getMessagesBlock();
        foreach ($this->retryMessages as $message) {
            if (!in_array($message, $block->getMessageCollection()->getItems(), true)) {
                $block->addMessage($message);
            }
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || $request->isAjax()) {
            return false;
        }
        $action = strtolower($request->getFullActionName());
        $route = self::ROUTES[$action] ?? null;
        if (!$route || !$this->authorization->isAllowed($route[2])) {
            return false;
        }
        $entity = $this->registry->registry($route[0]);
        $id = $request->getParam('order_id');
        if (!$entity instanceof $route[1] || $entity->getId() || (!is_int($id) && !is_string($id))
            || !ctype_digit((string) $id) || (int) $id <= 0 || (int) $entity->getOrderId() !== (int) $id
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            $layout = $this->salesLayout->prepare(
                $this->updates,
                $this->layouts,
                $theme,
                $action,
                'admin-1column',
                [],
                $this->additionalTemplates,
                DocumentDraft::SUBMIT_SLOTS
            );
            $type = match (true) {
                $entity instanceof Invoice => 'invoice',
                $entity instanceof Shipment => 'shipment',
                default => 'creditmemo',
            };
            $restored = $this->documentDrafts->forRequest($request, $type);
            $this->prepared = $layout ? $this->draft->prepare($entity, $layout, $restored) : null;
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento sales document creation.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function acceptsPostPage(Http $request): bool
    {
        $source = $request->getPostValue('sourceCode');
        $items = $request->getPostValue('items');

        return $request->getFullActionName() === self::SHIPMENT && !$request->isAjax()
            && is_string($source) && $source !== '' && is_array($items) && $items;
    }

    public function getUrl(): string
    {
        if ($this->request->isPost() && $this->request->getFullActionName() === self::SHIPMENT) {
            return $this->urls->getUrl(ShipmentSourcePage::ROUTE, [
                'order_id' => (int) $this->request->getParam('order_id'),
                '_query' => [SelectTheme::LEGACY_PARAM => 1],
            ]);
        }

        return $this->original->getUrl();
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }

    /**
     * Whether the order page asked for the form to show in its dialog. The request header survives Magento's
     * redirects (Invoice opens order_invoice/start, which redirects to order_invoice/new).
     */
    public function isDialog(): bool
    {
        return $this->request->getHeader(self::DIALOG_HEADER) === '1';
    }
}
