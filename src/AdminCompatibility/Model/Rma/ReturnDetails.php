<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

use Hyva\AdminCompatibility\Model\Sales\OrderDate;
use Magento\Backend\Block\Widget\Form\Container;
use Magento\Backend\Block\Widget\Grid\Extended;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Framework\DataObject;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;

/**
 * The Return page (adminhtml/rma/edit) read from Magento's own blocks.
 *
 * Request details, addresses, comments and tracking numbers come from the General Information tab's blocks; the
 * items come from the Return Items grid, cell by cell as its renderers print them for each item status, so the
 * native form posts exactly the original form's fields to Magento's save controller.
 */
class ReturnDetails
{
    private const CONTAINER = \Magento\Rma\Block\Adminhtml\Rma\Edit::class;
    private const FORM_ID = 'edit_form';
    private const TABS = [
        'general_section' => 'magento_rma_edit_tab_general',
        'items_section' => 'magento_rma_edit_tab_items'
    ];
    private const GENERAL = [
        'request_details', 'shipping_method', 'shipping_address', 'return_address', 'comments_history'
    ];
    private const COLUMNS = [
        'product_admin_name', 'product_admin_sku', 'qty_ordered', 'qty_requested', 'qty_authorized', 'qty_returned',
        'qty_approved', 'reason', 'condition', 'resolution', 'status', 'action',
    ];
    private const PSL_ALLOWED = 1;
    private const PSL_DISABLED = 2;

    /**
     * Wire the Return page's button, item cell, URL and date translators.
     *
     * @param ReturnButtons $buttons
     * @param ReturnItemCells $cells
     * @param UrlInterface $urls
     * @param OrderDate $dates
     */
    public function __construct(
        private readonly ReturnButtons $buttons,
        private readonly ReturnItemCells $cells,
        private readonly UrlInterface $urls,
        private readonly OrderDate $dates
    ) {
    }

    /**
     * Read the Return page's header, form, items, shipping and comments from Magento's own blocks.
     *
     * @param object $rma The return (Magento\Rma\Model\Rma).
     * @param LayoutInterface $layout
     * @return array
     * @throws ReturnRejected
     */
    public function prepare(object $rma, LayoutInterface $layout): array
    {
        $container = $layout->getBlock('magento_rma_edit');
        if (!$container instanceof Container || !is_a($container, self::CONTAINER)
            || !$container->getChildBlock('form') instanceof AbstractBlock
            || $layout->getChildNames($container->getNameInLayout())
                !== [$container->getChildBlock('form')->getNameInLayout()]
        ) {
            throw new ReturnRejected('rma.container', [
                'block' => 'magento_rma_edit',
                'children' => $container instanceof AbstractBlock
                    ? implode(',', $layout->getChildNames($container->getNameInLayout())) : '',
            ]);
        }
        $this->checkTabs($layout);
        $form = $container->getChildBlock('form');
        $form->setData('action', $container->getSaveUrl());
        $form->toHtml();
        $dataForm = $form->getForm();
        if (!$dataForm || (string) $dataForm->getId() !== self::FORM_ID || (string) $dataForm->getAction() === '') {
            throw new ReturnRejected('rma.form');
        }
        $hidden = [];
        foreach ($dataForm->getElements() as $element) {
            if ($element->getType() !== 'hidden') {
                throw new ReturnRejected('rma.form', ['element' => (string) $element->getId()]);
            }
            $hidden[] = ['name' => (string) $element->getName(), 'value' => (string) $element->getValue()];
        }

        $actions = $this->buttons->translate($layout, $container, self::FORM_ID, $this->urls->getCurrentUrl());
        $back = null;
        foreach ($actions as $index => $action) {
            if ($action['kind'] === 'back') {
                $back = $action;
                unset($actions[$index]);
            }
        }

        $details = $this->block($layout, 'request_details');
        $order = $details->getOrder();
        $items = $this->items($layout, $rma);

        return [
            'type' => 'rma',
            'documentId' => (int) $rma->getId(),
            'title' => (string) __('Return #%1', $rma->getIncrementId()),
            'status' => (string) $rma->getStatusLabel(),
            'tone' => $this->tone((string) $rma->getStatus()),
            'date' => $rma->getDateRequested()
                ? (string) $details->formatDate($rma->getDateRequested(), \IntlDateFormatter::MEDIUM, true) : '',
            'back' => $back ?? ['label' => (string) __('Back'), 'url' => $this->urls->getUrl('adminhtml/rma/index')],
            'actions' => array_values($actions),
            'form' => ['id' => self::FORM_ID, 'action' => (string) $dataForm->getAction(), 'hidden' => $hidden],
            'orderLabel' => '#' . $details->getOrderIncrementId(),
            'orderUrl' => (string) $details->getOrderLink(),
            'customer' => (string) $order->getCustomerName(),
            'customerUrl' => (string) ($details->getCustomerLink() ?: ''),
            'email' => (string) $order->getCustomerEmail(),
            'contactEmail' => (string) $details->getRmaData('customer_custom_email'),
            'shippingAddress' => $this->address(
                (string) $this->block($layout, 'shipping_address')->getOrderShippingAddress()
            ),
            'returnAddress' => $this->address((string) $this->block($layout, 'return_address')->getReturnAddress()),
        ] + $items + $this->shipping($layout) + $this->history($layout);
    }

    /**
     * Reject the page unless it shows exactly the stock tabs and General Information blocks.
     *
     * @param LayoutInterface $layout
     * @return void
     * @throws ReturnRejected
     */
    private function checkTabs(LayoutInterface $layout): void
    {
        $tabs = $layout->getBlock('magento_rma_edit_tabs');
        if (!$tabs instanceof Tabs) {
            throw new ReturnRejected('rma.tabs');
        }
        $entries = (array) (new \ReflectionClass(Tabs::class))->getProperty('_tabs')->getValue($tabs);
        $shown = [];
        foreach ($entries as $id => $tab) {
            if ($tab instanceof AbstractBlock && $tabs->canShowTab($tab)) {
                $shown[(string) $id] = $tab->getNameInLayout();
            }
        }
        if ($shown !== self::TABS) {
            throw new ReturnRejected('rma.tabs', ['tabs' => implode(',', array_keys($shown))]);
        }
        if ($layout->getChildNames('magento_rma_edit_tab_general') !== self::GENERAL) {
            throw new ReturnRejected(
                'rma.general',
                ['blocks' => implode(',', $layout->getChildNames('magento_rma_edit_tab_general'))]
            );
        }
        if ($layout->getChildNames('magento_rma_edit_tab_items') !== ['items_grid']) {
            throw new ReturnRejected(
                'rma.items',
                ['blocks' => implode(',', $layout->getChildNames('magento_rma_edit_tab_items'))]
            );
        }
        if ($layout->getChildNames('shipping_method') !== ['magento_rma_shipment_tracking']) {
            throw new ReturnRejected(
                'rma.shipping',
                ['blocks' => implode(',', $layout->getChildNames('shipping_method'))]
            );
        }
    }

    /**
     * The named General Information block.
     *
     * @param LayoutInterface $layout
     * @param string $name
     * @return AbstractBlock
     * @throws ReturnRejected
     */
    private function block(LayoutInterface $layout, string $name): AbstractBlock
    {
        $block = $layout->getBlock($name);
        if (!$block instanceof AbstractBlock) {
            throw new ReturnRejected('rma.general', ['block' => $name]);
        }
        return $block;
    }

    /**
     * The Return Items grid's columns and rows, with each splittable line's editable copy.
     *
     * The Return Items grid as its renderers print each cell, and for every line Magento lets split, the cells of
     * the editable copy its Split action adds.
     *
     * @param LayoutInterface $layout
     * @param object $rma
     * @return array{columns:array<string,string>,items:array,canClose:bool}
     * @throws ReturnRejected
     */
    private function items(LayoutInterface $layout, object $rma): array
    {
        $grid = $layout->getBlock('items_grid');
        if (!$grid instanceof Extended || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml') {
            throw new ReturnRejected('rma.items', ['block' => 'items_grid']);
        }
        $grid->setTemplate('')->toHtml();
        $columns = [];
        foreach ($grid->getColumns() as $id => $column) {
            $columns[(string) $id] = $column;
        }
        if (array_keys($columns) !== self::COLUMNS) {
            throw new ReturnRejected('rma.items.columns', ['columns' => implode(',', array_keys($columns))]);
        }
        $status = (new \ReflectionClass($grid))->hasProperty('_itemStatus')
            ? $this->property($grid, '_itemStatus') : null;
        if (!$status instanceof DataObject) {
            throw new ReturnRejected('rma.items', ['block' => 'items_grid']);
        }

        $rows = [];
        foreach ($grid->getCollection() as $row) {
            $rows[] = ['row' => $row, 'cells' => $this->rowCells($columns, $row)];
        }
        $splittable = array_filter($rows, fn (array $row): bool => $this->hasLink($row['cells']['action'], 'split'));
        if ($splittable) {
            // Magento's Split action loads the line again with every field editable (LoadSplitLine).
            $sequence = $status->getData('sequence_status');
            $special = $this->property($status, '_isSpecialStatus');
            $grid->setAllFieldsEditable();
            try {
                foreach (array_keys($splittable) as $index) {
                    $rows[$index]['split'] = $this->rowCells($columns, $rows[$index]['row']);
                }
            } finally {
                $status->setData('sequence_status', $sequence);
                $this->setProperty($status, '_isSpecialStatus', $special);
            }
        }

        $items = [];
        foreach ($rows as $row) {
            foreach ([$row['cells'], $row['split'] ?? []] as $cells) {
                if ($cells && $this->hasLink($cells['action'], 'details', true)) {
                    // Item attributes the merchant added are loaded into a details form Magento posts with the line.
                    throw new ReturnRejected('rma.items.attributes', ['item' => (int) $row['row']->getId()]);
                }
            }
            $items[] = [
                'id' => (string) $row['row']->getId(), 'cells' => $row['cells'], 'split' => $row['split'] ?? null
            ];
        }

        return [
            'columns' => array_map(static fn ($column): string => (string) $column->getHeader(), $columns),
            'items' => $items,
            'canClose' => (bool) $rma->canClose(),
        ];
    }

    /**
     * Each column's printed cell for one item, parsed into its parts.
     *
     * @param array $columns Grid columns by id.
     * @param DataObject $row
     * @return array<string,array>
     * @throws ReturnRejected
     */
    private function rowCells(array $columns, DataObject $row): array
    {
        $cells = [];
        foreach ($columns as $id => $column) {
            $parts = $this->cells->parse((string) $column->getRowField($row));
            if ($parts === null) {
                throw new ReturnRejected('rma.items.cell', ['column' => $id, 'item' => (int) $row->getId()]);
            }
            $cells[$id] = $parts;
        }
        return $cells;
    }

    /**
     * Whether a cell's parts include a link for the action, optionally only an enabled one.
     *
     * @param array $parts
     * @param string $action
     * @param bool $enabled
     * @return bool
     */
    private function hasLink(array $parts, string $action, bool $enabled = false): bool
    {
        foreach ($parts as $part) {
            if ($part['type'] === 'link' && $part['action'] === $action && (!$enabled || !$part['disabled'])) {
                return true;
            }
        }
        return false;
    }

    /**
     * The return's shipping label and tracking numbers.
     *
     * The label shipment, its label and the tracking numbers. Creating a label (carrier rates, packages) and the
     * packages window stay on the original page.
     *
     * @param LayoutInterface $layout
     * @return array{shipping:array,tracking:array}
     * @throws ReturnRejected
     */
    private function shipping(LayoutInterface $layout): array
    {
        $method = $this->block($layout, 'shipping_method');
        $tracking = $this->block($layout, 'magento_rma_shipment_tracking');
        $shipment = $method->getShipment();
        $label = null;
        if ($shipment && $shipment->getCarrierTitle()) {
            $label = [
                'carrier' => (string) $shipment->getCarrierTitle(),
                'method' => (string) $shipment->getMethodTitle(),
                'price' => trim(strip_tags((string) $method->getShippingPrice($shipment->getPrice()))),
            ];
        }

        $tracks = [];
        $helper = $tracking->getData('rmaHelper');
        foreach ($tracking->getAllTracks() as $track) {
            $tracks[] = [
                'carrier' => (string) $tracking->getCarrierTitle($track->getCarrierCode()),
                'title' => (string) $track->getCarrierTitle(),
                'number' => (string) $track->getTrackNumber(),
                'url' => !$track->isCustom() && is_object($helper)
                    ? (string) $helper->getTrackingPopupUrlBySalesModel($track) : '',
                'remove' => (string) $tracking->getRemoveUrl($track),
            ];
        }
        $carriers = ['custom' => (string) __('Custom Value')];
        foreach ((array) $tracking->getCarriers() as $code => $name) {
            $carriers[(string) $code] = (string) $name;
        }

        return [
            'shipping' => [
                'label' => $label,
                'canCreateLabel' => (int) $method->getIsPsl() === self::PSL_ALLOWED,
                'labelDisabled' => (int) $method->getIsPsl() === self::PSL_DISABLED,
                'printLabel' => $shipment && $shipment->getShippingLabel()
                    ? $this->urls->getUrl('adminhtml/rma/printLabel', ['id' => $method->getRma()->getId()]) : '',
                'hasPackages' => (bool) ($shipment && $shipment->getPackages()),
            ],
            'tracking' => [
                'tracks' => $tracks,
                'carriers' => $carriers,
                'add' => (string) $tracking->getSubmitUrl(),
            ],
        ];
    }

    /**
     * The comments history and the form for adding a comment.
     *
     * @param LayoutInterface $layout
     * @return array{history:array,comment:array}
     */
    private function history(LayoutInterface $layout): array
    {
        $block = $this->block($layout, 'comments_history');
        $customer = (string) $block->getOrder()->getCustomerName();
        $history = [];
        foreach ($block->getComments() as $comment) {
            $history[] = [
                'status' => $comment->getIsAdmin() ? (string) __('Customer Service') : $customer,
                ...$this->dates->fields($comment->getCreatedAt()),
                'note' => trim(strip_tags((string) $comment->getComment())),
                'notified' => (bool) $comment->getIsCustomerNotified(),
                'visible' => (bool) $comment->getIsVisibleOnFront(),
            ];
        }

        return [
            'history' => $history,
            'comment' => [
                'url' => (string) $block->getSubmitUrl(),
                'canNotify' => (bool) $block->canSendCommentEmail(),
                'edit' => ''
            ],
        ];
    }

    /**
     * Magento's address markup as plain text, one line per address line.
     *
     * @param string $html
     * @return string
     */
    private function address(string $html): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's address markup for plain text.
        $text = html_entity_decode(
            strip_tags((string) preg_replace('~<br\s*/?>~i', "\n", $html)),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );
        return trim((string) preg_replace(["/[ \t]+/", "/\n\s*\n+/", "/ *\n */"], [' ', "\n", "\n"], $text));
    }

    /**
     * The status pill tone for a return status code.
     *
     * @param string $status
     * @return string
     */
    private function tone(string $status): string
    {
        return match ($status) {
            'processed_closed' => 'success',
            'closed' => 'neutral',
            'rejected_on_item' => 'danger',
            'pending' => 'warning',
            default => 'info',
        };
    }

    /**
     * Read a protected property of a Magento block.
     *
     * @param object $object
     * @param string $name
     * @return mixed
     */
    private function property(object $object, string $name): mixed
    {
        $property = new \ReflectionProperty($object, $name);
        return $property->getValue($object);
    }

    /**
     * Write a protected property of a Magento block.
     *
     * @param object $object
     * @param string $name
     * @param mixed $value
     * @return void
     */
    private function setProperty(object $object, string $name, mixed $value): void
    {
        (new \ReflectionProperty($object, $name))->setValue($object, $value);
    }
}
