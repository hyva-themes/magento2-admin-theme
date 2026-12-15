<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Model\Csp\NativeInlineScripts;
use Hyva\AdminFoundation\Model\Routing\FallbackDiagnostics;
use Magento\Backend\Block\Template;
use Magento\Bundle\Block\Adminhtml\Sales\Order\Items\Renderer as BundleRenderer;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\InventoryShippingAdminUi\Block\Adminhtml\Shipment\Inventory;
use Magento\Sales\Block\Adminhtml\Order\Creditmemo\Create\Adjustments;
use Magento\Sales\Block\Adminhtml\Order\Creditmemo\Create\Form as CreditmemoForm;
use Magento\Sales\Block\Adminhtml\Order\Creditmemo\Create\Items as CreditmemoItems;
use Magento\Sales\Block\Adminhtml\Order\Invoice\Create\Form as InvoiceForm;
use Magento\Sales\Block\Adminhtml\Order\Invoice\Create\Items as InvoiceItems;
use Magento\Sales\Block\Adminhtml\Order\View\Info;
use Magento\Sales\Block\Adminhtml\Totals;
use Magento\Sales\Controller\Adminhtml\Order\View;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Shipment;
use Magento\Sales\ViewModel\CreditMemo\Create\ItemsToRender;
use Magento\Shipping\Block\Adminhtml\Create;
use Magento\Shipping\Block\Adminhtml\Create\Form as ShipmentForm;
use Magento\Shipping\Block\Adminhtml\Create\Items as ShipmentItems;
use Magento\Shipping\Block\Adminhtml\Order\Tracking;
use Magento\Shipping\Block\Adminhtml\Order\Tracking\Invoice as InvoiceTracking;

class DocumentDraft
{
    public const SUBMIT_SLOTS = ['submit_before', 'submit_after'];
    /**
     * Magento's own hooks on each document form that the native form keeps (inert classes and ids from the stock
     * templates), so that other modules' self-contained scripts find the quantity inputs, buttons and fields they
     * address. A script that looks up anything else keeps Magento's original page.
     */
    public const FORM_HOOKS = [
        'invoice' => [
            'classes' => ['qty-input', 'submit-button', 'update-button'],
            'ids' => ['edit_form', 'invoice_comment_text', 'notify_customer', 'send_email'],
        ],
        'shipment' => [
            'classes' => ['qty-item', 'submit-button'],
            'ids' => ['edit_form', 'shipment_comment_text', 'notify_customer', 'send_email'],
        ],
        'creditmemo' => [
            'classes' => ['qty-input', 'submit-button', 'update-button', 'update-totals-button'],
            'ids' => ['edit_form', 'creditmemo_comment_text', 'notify_customer', 'send_email'],
        ],
    ];

    /** @var array<int,array<string,array<string,string>>|null> */
    private array $submitBlocks = [];

    /**
     * @param array<string, array{class?: string, block?: string, visible: string, native?: bool, template?: string}>
     *        $optionalControls Controls other modules add to the document form, by layout name. `class` is the
     *        block's view model, `block` the block itself; `visible` names the method that says whether it prints a
     *        control. A control that is not `native` keeps the original page while it is visible. A native control
     *        with a `template` renders that template with the original block as `control`, and Update totals renders
     *        it again from Magento's recalculated document.
     */
    public function __construct(
        private readonly OrderDetails $orders,
        private readonly DocumentDetails $documents,
        private readonly AuthorizationInterface $authorization,
        private readonly ShipmentPackaging $packaging,
        private readonly BundleFinancialDraft $bundleDraft,
        private readonly BundleDocumentItems $bundleItems,
        private readonly FallbackDiagnostics $diagnostics,
        private readonly array $optionalControls = [],
        private readonly ?PlainBlockMarkup $markup = null,
        private readonly ?NativeInlineScripts $inlineScripts = null
    ) {
    }

    /**
     * What other modules' blocks print around the submit button, by slot and layout name.
     *
     * A block that prints nothing is left out. A block prints in place when its output is plain markup, optionally
     * with self-contained inline scripts that look up only its own markup and the form's stock hooks (`FORM_HOOKS`),
     * or when it declares its template native (the `hyva_admin_native_template` argument or the sales layout's
     * `nativeBlocks`). The inline scripts of the printed blocks are allowed on the native page by the hash of their
     * exact text. Null, with the reason recorded, when one needs Magento's script runtime or is a container.
     *
     * @param LayoutInterface $layout
     * @return array<string,array<string,string>>|null
     */
    public function submitBlocks(LayoutInterface $layout): ?array
    {
        $key = spl_object_id($layout);
        if (array_key_exists($key, $this->submitBlocks)) {
            return $this->submitBlocks[$key];
        }
        $blocks = [];
        $scripts = [];
        $markup = $this->markup ?? new PlainBlockMarkup();
        $hooks = self::FORM_HOOKS[$this->formType($layout)] ?? [];
        foreach (self::SUBMIT_SLOTS as $slot) {
            foreach (array_diff($layout->getChildNames($slot), array_keys($this->optionalControls)) as $name) {
                $block = $layout->getBlock($name);
                $html = trim((string) $layout->renderElement($name));
                if ($html === '' && $block) {
                    continue;
                }
                if ($block instanceof AbstractBlock && $this->documents->isNativeBlock($block)) {
                    $inspection = ['blocker' => null, 'detail' => null, 'scripts' => $markup->inlineScripts($html)];
                } else {
                    $inspection = $block
                        ? $markup->inspect($html, $hooks)
                        : ['blocker' => 'container', 'detail' => null, 'scripts' => []];
                }
                if ($inspection['blocker'] !== null) {
                    $this->diagnostics->record(
                        'document-submit-block-unsupported',
                        ['block' => (string) $name, 'needs' => $inspection['blocker']]
                            + ($inspection['detail'] !== null ? ['detail' => $inspection['detail']] : [])
                    );
                    return $this->submitBlocks[$key] = null;
                }
                array_push($scripts, ...$inspection['scripts']);
                $blocks[$slot][(string) $name] = $html;
            }
        }
        if ($scripts && !$this->inlineScripts) {
            $this->diagnostics->record('document-submit-block-unsupported', ['needs' => 'script-policy']);
            return $this->submitBlocks[$key] = null;
        }
        foreach ($scripts as $script) {
            $this->inlineScripts->allow($script);
        }

        return $this->submitBlocks[$key] = $blocks;
    }

    /**
     * Which document form the layout holds, for its stock hooks.
     *
     * @param LayoutInterface $layout
     * @return string `invoice`, `shipment`, `creditmemo`, or '' when unknown.
     */
    private function formType(LayoutInterface $layout): string
    {
        $form = $layout->getBlock('form');

        return match (true) {
            $form instanceof ShipmentForm => 'shipment',
            $form instanceof InvoiceForm => 'invoice',
            $form instanceof CreditmemoForm => 'creditmemo',
            default => '',
        };
    }

    public function prepare(Invoice|Creditmemo|Shipment $entity, LayoutInterface $layout, ?array $restored = null): ?array
    {
        $order = $entity->getOrder();
        $form = $layout->getBlock('form');
        $items = $layout->getBlock('order_items');
        $info = $layout->getBlock('order_info');
        if (!$info instanceof Info || $this->documents->usesOptionalBlocks($layout, $order)) {
            return null;
        }
        if ($entity instanceof Shipment) {
            return $form instanceof ShipmentForm && $items instanceof ShipmentItems
                ? $this->shipment($entity, $form, $items, $info, $restored)
                : null;
        }
        $invoice = $entity instanceof Invoice;
        if ($invoice
            ? (!$form instanceof InvoiceForm || !$items instanceof InvoiceItems)
            : (!$form instanceof CreditmemoForm || !$items instanceof CreditmemoItems)
        ) {
            return null;
        }
        $amounts = $this->amounts($items, $restored);
        $paymentDetails = $this->documents->paymentDetails($entity, $layout);
        if ($amounts === null || $paymentDetails === null) {
            return null;
        }

        $orderLabel = (string) __('Order %1', $order->getIncrementId());
        $context = $this->orders->context($order, $info);
        $orderUrl = $this->authorization->isAllowed(View::ADMIN_RESOURCE) ? $info->getViewUrl($order->getId()) : '';
        $data = [
            'type' => $invoice ? 'invoice' : 'creditmemo',
            'title' => $invoice ? __('New invoice') : __('New credit memo'),
            'orderLabel' => $orderLabel,
            'orderNumber' => (string) $order->getIncrementId(),
            'paymentMethod' => (string) $order->getPayment()?->getMethod(),
            'backUrl' => $orderUrl,
            'saveUrl' => $form->getSaveUrl(),
            'updateUrl' => $items->getUpdateUrl(),
            'editable' => (bool) $items->canEditQty(),
            'canEmail' => $invoice ? $items->canSendInvoiceEmail() : $items->canSendCreditmemoEmail(),
            'comment' => (string) $entity->getCommentText(),
            'paymentDetails' => $paymentDetails,
            'submitBlocks' => $this->submitBlocks($layout) ?? [],
        ];
        if ($invoice) {
            $data += $this->invoiceControls($form, $items, $layout);
        } else {
            $data['onlineRefund'] = $entity->canRefund() && (bool) $entity->getInvoice()?->getTransactionId();
        }
        if ($restored !== null) {
            $data['comment'] = $restored['comment'];
            $data['notify'] = $restored['notify'];
            $data['sendEmail'] = $restored['sendEmail'];
            $data['requirePreview'] = true;
            if ($invoice) {
                foreach ($amounts['items'] as &$item) {
                    $qty = $restored['items'][$item['orderItemId']] ?? null;
                    if ($qty !== null && ($item['showQty'] ?? true) && ($item['editQty'] ?? $data['editable'])) {
                        $item['qty'] = $qty;
                    }
                }
                unset($item);
                $data['captureCase'] = $restored['captureCase'] === 'online' ? '' : ($restored['captureCase'] ?? '');
                $data['createShipment'] = $data['ship'] && !$data['shipmentMismatch'] && $restored['createShipment'];
                $data['tracks'] = $restored['tracks'];
            } else {
                foreach (array_intersect_key($restored['adjustments'], $amounts['adjustments']) as $name => $value) {
                    $amounts['adjustments'][$name]['value'] = $value;
                }
                $data['additionalAdjustments'] = array_diff_key($restored['adjustments'], $amounts['adjustments']);
            }
        }

        return $data + $amounts + $context;
    }

    private function shipment(
        Shipment $entity,
        ShipmentForm $form,
        ShipmentItems $block,
        Info $info,
        ?array $restored
    ): ?array {
        $layout = $form->getLayout();
        $page = $layout->getBlock('sales_shipment_create');
        $tracking = $layout->getBlock('shipment_tracking');
        $inventory = $layout->getBlock('inventory_shipment');
        if (!$page instanceof Create || !$tracking instanceof Tracking || !$this->documents->supports($entity, includeBundle: true)
            || !$this->supportsControls($layout)
            || array_filter(
                $layout->getChildNames('order_item_extra_info'),
                fn (string $name): bool => !$this->documents->readsItemExtra($layout->getBlock($name))
            )
            || array_diff($layout->getChildNames('extra_shipment_info'), ['inventory_shipment'])
            || ($inventory && !$inventory instanceof Inventory)
        ) {
            return null;
        }
        $order = $entity->getOrder();
        $items = $this->documents->items($entity, $block, $entity->getAllItems(), $this->bundleShipment(...));
        $paymentDetails = $this->documents->paymentDetails($entity, $layout);
        $shippingCharges = $this->documents->shipmentCharges($order, $layout);
        if ($items === null || $paymentDetails === null || $shippingCharges === null) {
            return null;
        }
        $packaging = $block->canCreateShippingLabel()
            ? $this->packaging->prepareDraft($entity, $layout, array_filter($items, static fn (array $item): bool => $item['showQty'] ?? true))
            : [];
        if ($packaging === null) {
            return null;
        }
        $source = $inventory ? $inventory->getSourceCode() : null;
        $back = $page->getBackUrl();
        $changeSource = str_contains(strtolower($back), '/inventoryshipping/sourceselection/');
        $tracks = [];
        foreach ($entity->getTracks() ?? [] as $track) {
            $tracks[] = [
                'carrier_code' => (string) $track->getCarrierCode(),
                'title' => (string) $track->getTitle(),
                'number' => (string) $track->getTrackNumber(),
            ];
        }
        $editable = (bool) $block->canShipPartiallyItem();
        if ($restored !== null) {
            $tracks = $restored['tracks'];
            if (!$restored['reallocated'] && ($restored['sourceCode'] === null || $source === $restored['sourceCode'])) {
                if ($packaging) {
                    $packaging['recoveredPackages'] = $restored['packages'] ?? [];
                    if ($packaging['recoveredPackages']) {
                        $packaging['retryToken'] = $restored['token'];
                    }
                }
                foreach ($items as &$item) {
                    $qty = $restored['items'][$item['orderItemId']] ?? '0';
                    if ($item['editQty'] ?? $editable) {
                        $item['maxQty'] = $item['qty'];
                        $item['qty'] = $qty;
                    } else {
                        $item['selected'] = (float) $qty > 0;
                    }
                }
                unset($item);
            }
            if ($changeSource) {
                $back = $page->getUrl(ShipmentSourcePage::ROUTE, [
                    'order_id' => $order->getId(),
                    '_query' => [DocumentFormDraft::retryParam('shipment') => $restored['token']],
                ]);
            }
        }

        return [
            'type' => 'shipment',
            'title' => __('New shipment'),
            'orderLabel' => __('Order %1', $order->getIncrementId()),
            'orderNumber' => (string) $order->getIncrementId(),
            'paymentMethod' => (string) $order->getPayment()?->getMethod(),
            'backUrl' => $changeSource || $this->authorization->isAllowed(View::ADMIN_RESOURCE) ? $back : '',
            'backLabel' => $changeSource ? __('Change source') : '',
            'saveUrl' => $form->getSaveUrl(),
            'editable' => $editable,
            'canEmail' => $block->canSendShipmentEmail(),
            'comment' => $restored['comment'] ?? (string) $entity->getCommentText(),
            'notify' => $restored['notify'] ?? false,
            'sendEmail' => $restored['sendEmail'] ?? false,
            'items' => $items,
            'canSubmit' => (float) $entity->getTotalQty() > 0,
            'carriers' => $tracking->getCarriers(),
            'packaging' => $packaging,
            'tracks' => $tracks,
            'sourceCode' => $source,
            'sourceName' => $source ? $inventory->getSourceName($source) : '',
            'paymentDetails' => $paymentDetails,
            'shippingCharges' => $shippingCharges,
            'submitBlocks' => $this->submitBlocks($layout) ?? [],
        ] + $this->orders->context($order, $info);
    }

    private function bundleShipment(Shipment $entity, BundleRenderer $renderer, Shipment\Item $parent): ?array
    {
        $group = $parent->getShipment() === $entity ? $renderer->getChildren($parent) : null;
        $lines = $group ? $this->bundleItems->describe($renderer, $parent, $group) : null;
        if ($lines === null) {
            return null;
        }

        $rows = [];
        foreach ($lines as ['item' => $item, 'orderItem' => $orderItem, 'label' => $label]) {
            $showQty = $renderer->isShipmentSeparately($item);
            $rows[] = $label + [
                'orderItemId' => (int) $orderItem->getId(),
                'qty' => (string) (float) $item->getQty(),
                'ordered' => (string) (float) $orderItem->getQtyOrdered(),
                'decimal' => (bool) $orderItem->getIsQtyDecimal(),
                'showQty' => $showQty,
                'editQty' => $showQty,
            ];
        }

        return $rows;
    }

    public function amounts(InvoiceItems|CreditmemoItems $block, ?array $restored = null): ?array
    {
        $entity = $block->getSource();
        if ((!$entity instanceof Invoice && !$entity instanceof Creditmemo) || !$this->documents->supports($entity, true)
            || !$this->supportsControls($block->getLayout())
        ) {
            return null;
        }
        $creditmemo = $entity instanceof Creditmemo;
        $totals = $block->getChildBlock($creditmemo ? 'creditmemo_totals' : 'invoice_totals');
        $itemsToRender = $block->getData('itemsToRenderViewModel');
        if (!$totals instanceof Totals || ($creditmemo && !$itemsToRender instanceof ItemsToRender)) {
            return null;
        }
        if ($block instanceof CreditmemoItems) {
            $block->canReturnItemsToStock();
        }
        $items = $this->documents->items(
            $entity,
            $block,
            $creditmemo ? $itemsToRender->getItems() : $entity->getAllItems(),
            $this->bundleDraft->rows(...)
        );
        $adjustments = $totals->getChildBlock('adjustments');
        if ($creditmemo && !$adjustments instanceof Adjustments) {
            return null;
        }
        $summary = $this->orders->totals($totals, $entity->getOrder(), $creditmemo ? [$adjustments->getNameInLayout()] : []);
        if ($items === null || $summary === null) {
            return null;
        }

        return [
            'items' => $items,
            'totals' => $summary,
            'adjustments' => $adjustments instanceof Adjustments ? $this->adjustments($adjustments, $entity) : [],
            'canSubmit' => $creditmemo || (float) $entity->getTotalQty() > 0,
            'controls' => $this->controls($block->getLayout(), $restored),
        ];
    }

    /**
     * Native templates of the visible declared controls, keyed by the original block name.
     */
    private function controls(LayoutInterface $layout, ?array $restored): array
    {
        $controls = [];
        foreach ($this->optionalControls as $name => $definition) {
            $control = $layout->getBlock($name);
            if (!$control || empty($definition['native']) || empty($definition['template'])
                || !$this->controlSubject($control, $definition)->{$definition['visible']}()
            ) {
                continue;
            }
            $html = trim((string) $layout->createBlock(Template::class)
                ->setTemplate($definition['template'])
                ->setData('control', $control)
                ->setData('restored', $restored)
                ->toHtml());
            if ($html !== '') {
                $controls[$name] = $html;
            }
        }

        return $controls;
    }

    private function controlSubject(mixed $control, array $definition): mixed
    {
        return isset($definition['block']) ? $control : $control->getData('view_model');
    }

    private function supportsControls(LayoutInterface $layout): bool
    {
        foreach ($this->optionalControls as $name => $definition) {
            $control = $layout->getBlock($name);
            if ($control) {
                $subject = $this->controlSubject($control, $definition);
                $class = (string) ($definition['block'] ?? $definition['class'] ?? '');
                if ($class === '' || !$subject instanceof $class
                    || (empty($definition['native']) && $subject->{$definition['visible']}())
                ) {
                    return false;
                }
            }
        }
        if ($this->submitBlocks($layout) === null) {
            return false;
        }
        $children = array_merge(
            $layout->getChildNames('order_payment_additional'),
            $layout->getChildNames('extra_customer_info')
        );

        return !array_diff($children, array_keys($this->optionalControls));
    }

    private function invoiceControls(InvoiceForm $form, InvoiceItems $items, LayoutInterface $layout): array
    {
        $toggle = !$form->getOrder()->getIsVirtual() && $form->canCreateShipment() && $form->canShipPartiallyItem();
        $forced = (bool) $form->getForcedShipmentCreate();
        $tracking = $layout->getBlock('tracking');

        return [
            'capture' => $items->isCaptureAllowed()
                ? ($items->canCapture() ? 'choice' : ($items->isGatewayUsed() ? 'offline' : ''))
                : '',
            'ship' => $toggle,
            'forcedShipment' => $forced,
            'shipmentMismatch' => $toggle && !$forced && $form->hasInvoiceShipmentTypeMismatch(),
            'carriers' => $toggle && $tracking instanceof InvoiceTracking ? $tracking->getCarriers() : [],
        ];
    }

    private function adjustments(Adjustments $block, Creditmemo $entity): array
    {
        return [
            'shipping_amount' => ['label' => $block->getShippingLabel(), 'value' => $block->formatValue($block->getShippingAmount())],
            'adjustment_positive' => ['label' => __('Adjustment Refund'), 'value' => $block->formatValue($entity->getBaseAdjustmentPositive())],
            'adjustment_negative' => ['label' => __('Adjustment Fee'), 'value' => $block->formatValue($entity->getBaseAdjustmentNegative())],
        ];
    }
}
