<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminFoundation\Model\Layout\ResetTheme;
use Hyva\AdminFoundation\Model\Routing\PageHooksInterface;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\App\Action;
use Magento\Backend\Block\Widget\Button\Toolbar\Container as ToolbarButton;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Controller\Adminhtml\Order\Creditmemo\View as CreditmemoView;
use Magento\Sales\Controller\Adminhtml\Order\Invoice\View as InvoiceView;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Shipping\Controller\Adminhtml\Order\Shipment\View as ShipmentView;
use Psr\Log\LoggerInterface;

class DocumentPage implements ThemeRouteCapabilityInterface, ArgumentInterface, PageHooksInterface
{
    private const ROUTES = [
        'sales_order_invoice_view' => ['invoice', Invoice::class, InvoiceView::ADMIN_RESOURCE],
        'adminhtml_order_shipment_view' => ['shipment', Shipment::class, ShipmentView::ADMIN_RESOURCE],
        'sales_order_creditmemo_view' => ['creditmemo', Creditmemo::class, CreditmemoView::ADMIN_RESOURCE],
    ];

    private ?array $prepared = null;
    private array $messagesBeforeView = [];

    public function __construct(
        private readonly Registry $registry,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly ResetTheme $themes,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly LegacyLayoutFactory $layouts,
        private readonly DocumentDetails $details,
        private readonly ManagerInterface $messages,
        private readonly LoggerInterface $logger
    ) {
    }

    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        $route = self::ROUTES[strtolower($this->request->getFullActionName())] ?? null;
        if ($route && $this->registry->registry('current_' . $route[0]) instanceof $route[1]) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || $request->isAjax()) {
            return false;
        }
        $handle = strtolower($request->getFullActionName());
        $route = self::ROUTES[$handle] ?? null;
        if (!$route || !$this->authorization->isAllowed($route[2])) {
            return false;
        }
        [$type, $class] = $route;
        $entity = $this->registry->registry('current_' . $type);
        $id = $request->getParam($type . '_id');
        if (!$entity instanceof $class || (!is_int($id) && !is_string($id)) || !ctype_digit((string) $id)
            || (int) $id <= 0 || (int) $entity->getId() !== (int) $id
        ) {
            return false;
        }
        if ($this->prepared !== null) {
            return true;
        }

        try {
            if (!$this->details->supports($entity, includeBundle: true)) {
                return false;
            }
            $layout = $this->salesLayout->prepare(
                $this->updates,
                $this->layouts,
                $theme,
                $handle,
                'admin-1column',
                deferredBlockSlots: ['order_info'],
                toolbarButtons: true
            );
            $this->prepared = $layout ? $this->details->prepare($entity, $layout, $type, $request->getParam('come_from')) : null;
        } catch (\Throwable $error) {
            $this->logger->debug('Cannot translate Magento sales document.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    public function beforeExecute(Action $action): void
    {
        $this->messagesBeforeView = $this->messages->getMessages()->getItems();
    }

    public function afterExecute(Action $action, ResultInterface $result): ResultInterface
    {
        if ($result instanceof Page && $this->prepared !== null
            && $this->themes->matches($this->design->getDesignTheme(), SelectTheme::SHELL_THEME)
        ) {
            $layout = $result->getLayout();
            $view = $layout->getBlock('sales_' . $this->prepared['type'] . '_view');
            if ($view) {
                // Magento's controller needs the original block to configure its Back action.
                foreach ($layout->getAllBlocks() as $block) {
                    if ($block === $view || ($block instanceof ToolbarButton && $block->getContext() === $view)) {
                        $layout->unsetElement($block->getNameInLayout());
                    }
                }
            }
            // The document actions show the buttons of other modules' toolbar blocks.
            $this->salesLayout->removeButtonContributors($layout);
            if ($this->messagesBeforeView && $layout->getBlock('hyva.admin.sales.document.view')) {
                $layout->initMessages();
                $messages = $layout->getMessagesBlock();
                foreach ($this->messagesBeforeView as $message) {
                    if (!in_array($message, $messages->getMessageCollection()->getItems(), true)) {
                        $messages->addMessage($message);
                    }
                }
            }
        }

        return $result;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
