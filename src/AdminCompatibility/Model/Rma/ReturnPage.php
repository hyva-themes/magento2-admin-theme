<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayoutFactory;
use Hyva\AdminCompatibility\Model\Sales\StockSalesLayout;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Hyva\AdminFoundation\Model\Routing\ThemeRouteCapabilityInterface;
use Magento\Framework\App\Area;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\View;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\Layout\ProcessorFactory;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;

/**
 * Adobe Commerce Returns: the New Return order picker and form and the Return page, read from Magento's own blocks.
 *
 * Magento_Rma is optional, so its classes are named as strings here. The pages post Magento's field names to
 * Magento's own save, comment, tracking and close controllers. A shape the translation does not read keeps the
 * original page with an `rma.*` fallback reason.
 */
class ReturnPage implements ThemeRouteCapabilityInterface, ArgumentInterface
{
    public const EDIT = 'adminhtml_rma_edit';
    public const CREATE = 'adminhtml_rma_new';
    public const CHOOSE = 'adminhtml_rma_chooseorder';
    private const ACTIONS = [self::EDIT, self::CREATE, self::CHOOSE];
    private const RESOURCE = 'Magento_Rma::magento_rma';
    private const RMA = 'Magento\\Rma\\Model\\Rma';
    private const STOCK_LAYOUT = 'admin-2columns-left';
    private const CHOOSE_LAYOUT = 'admin-1column';
    /** Templates of the stock Returns layouts, read by the translation and never rendered on the native page. */
    public const TEMPLATES = [
        'Magento_Rma::edit/general.phtml', 'Magento_Rma::edit/general/details.phtml',
        'Magento_Rma::edit/shippingmethod.phtml', 'Magento_Rma::edit/shipping/tracking.phtml',
        'Magento_Rma::edit/general/shippingaddress.phtml', 'Magento_Rma::edit/general/returnadress.phtml',
        'Magento_Rma::edit/general/history.phtml', 'Magento_Rma::edit/items.phtml', 'Magento_Rma::edit/details.phtml',
        'Magento_Rma::edit/reason.phtml', 'Magento_Rma::edit/mask.phtml', 'Magento_Rma::edit/js.phtml',
        'Magento_Rma::new/general.phtml', 'Magento_Rma::new/general/details.phtml',
        'Magento_Rma::new/general/history.phtml', 'Magento_Rma::new/general/confirmation.phtml',
        'Magento_Rma::new/items.phtml', 'Magento_Rma::edit/bundle/js.phtml',
        'Magento_Rma::create/form.phtml', 'Magento_Rma::create/order.phtml',
    ];

    private ?array $prepared = null;

    public function __construct(
        private readonly Registry $registry,
        private readonly Http $request,
        private readonly DesignInterface $design,
        private readonly AuthorizationInterface $authorization,
        private readonly ProcessorFactory $updates,
        private readonly StockSalesLayout $salesLayout,
        private readonly LegacyLayoutFactory $layouts,
        private readonly ReturnDetails $details,
        private readonly ReturnDraft $draft,
        private readonly ReturnOrders $orders,
        private readonly DiscoveredListing $listing,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Magento's Returns controllers register the return or order and then load the layout: choose the theme again.
     */
    public function beforeCreate(PageFactory $factory, $isView = false, array $arguments = []): ?array
    {
        $action = strtolower($this->request->getFullActionName());
        if (in_array($action, self::ACTIONS, true) && $this->record($action) !== null) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($this->prepared !== null && $action !== self::CHOOSE) {
                return [$isView, ['isIsolated' => true] + $arguments];
            }
        }

        return null;
    }

    /**
     * Magento's Returns controllers load the legacy View's layout after registering the return or the order. The
     * View created its page before the controller ran, so the order picker binds its grid to that page here.
     */
    public function beforeLoadLayout(View $view): void
    {
        $action = strtolower($this->request->getFullActionName());
        if (in_array($action, self::ACTIONS, true) && $this->record($action) !== null) {
            $this->design->setDesignTheme($this->design->getDesignTheme(), Area::AREA_ADMINHTML);
            if ($action === self::CHOOSE && $this->prepared !== null) {
                $this->listing->bind($view->getPage(), $action);
            }
        }
    }

    public function prepareForTheme(RequestInterface $request, ThemeInterface $theme): bool
    {
        if (!$request instanceof Http || !$request->isGet() || $request->isAjax()) {
            return false;
        }
        $action = strtolower($request->getFullActionName());
        if (!in_array($action, self::ACTIONS, true) || !$this->authorization->isAllowed(self::RESOURCE)) {
            return false;
        }
        $record = $this->record($action);
        if ($record === null) {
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
                $action === self::CHOOSE ? self::CHOOSE_LAYOUT : self::STOCK_LAYOUT,
                [],
                self::TEMPLATES
            );
            if ($layout === null) {
                $this->diagnostics->record('rma.layout', ['handle' => $action]);
                return false;
            }
            $this->prepared = match ($action) {
                self::EDIT => $this->details->prepare($record, $layout),
                self::CREATE => $this->draft->prepare($record, $layout),
                self::CHOOSE => $this->orders->prepare($layout, $request),
            };
        } catch (ReturnRejected $rejection) {
            $this->diagnostics->record($rejection->reason, ['handle' => $action] + $rejection->context);
        } catch (\Throwable $error) {
            $this->diagnostics->record('rma.preparation_failed', ['handle' => $action]);
            $this->logger->debug('Cannot translate the Magento return page.', ['exception' => $error]);
        }

        return $this->prepared !== null;
    }

    /**
     * The return (edit), the order (new) or the create model (order picker) Magento's controller registered.
     */
    private function record(string $action): ?object
    {
        if ($action === self::CHOOSE) {
            $model = $this->registry->registry('rma_create_model');
            return is_object($model) && $this->request->getParam('order_id') === null
                && $this->registry->registry('current_order') === null && $this->registry->registry('current_rma') === null
                ? $model : null;
        }
        if ($action === self::EDIT) {
            $rma = $this->registry->registry('current_rma');
            $id = $this->request->getParam('id');
            return is_object($rma) && is_a($rma, self::RMA) && $this->isId($id) && (int) $rma->getId() === (int) $id
                ? $rma : null;
        }
        $order = $this->registry->registry('current_order');
        $id = $this->request->getParam('order_id');

        return $order instanceof Order && $this->isId($id) && (int) $order->getId() === (int) $id
            && $this->registry->registry('rma_create_model') !== null && $this->registry->registry('current_rma') === null
            ? $order : null;
    }

    private function isId(mixed $id): bool
    {
        return (is_int($id) || is_string($id)) && ctype_digit((string) $id) && (int) $id > 0;
    }

    public function getPrepared(): ?array
    {
        return $this->prepared;
    }
}
