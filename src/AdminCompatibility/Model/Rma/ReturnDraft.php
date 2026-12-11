<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

use Magento\Backend\Block\Widget\Form\Container;
use Magento\Backend\Block\Widget\Grid\Extended;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Model\Order;

/**
 * The New Return form (adminhtml/rma/new) read from Magento's own blocks.
 *
 * The returnable order items come from Magento's order items grid of the Return Items tab, the per-item fields
 * (quantity, reason with its "other" text, condition, resolution) from the hidden template form Magento clones for
 * every line, and contact email, comment and confirmation email from the General Information tab. Lines post as
 * `items[newN][...]` with the order item id, as Magento's own form does.
 */
class ReturnDraft
{
    private const CONTAINER = \Magento\Rma\Block\Adminhtml\Rma\NewRma::class;
    private const FORM_ID = 'edit_form';
    private const TABS = ['general_section' => 'magento_rma_new_tab_general', 'items_section' => 'magento_rma_new_tab_items'];
    private const GENERAL = ['request_details', 'shipping_address', 'return_address', 'comments_history', 'return_confirmation'];
    private const ORDER_COLUMNS = ['select', 'product_name', 'sku', 'price', 'available_qty'];
    private const LINE_COLUMNS = [
        'product_name', 'product_sku', 'qty_ordered', 'qty_requested', 'reason', 'condition', 'resolution', 'action',
    ];
    private const FIELDS = ['product_name', 'product_sku', 'qty_ordered', 'qty_requested', 'reason_other', 'reason',
        'condition', 'resolution', 'delete_link', 'add_details_link'];

    public function __construct(
        private readonly ReturnButtons $buttons,
        private readonly ReturnItemCells $cells,
        private readonly EavConfig $eavConfig,
        private readonly UrlInterface $urls
    ) {
    }

    /**
     * @throws ReturnRejected
     */
    public function prepare(Order $order, LayoutInterface $layout): array
    {
        $container = $layout->getBlock('magento_rma_new');
        if (!$container instanceof Container || !is_a($container, self::CONTAINER)
            || !$container->getChildBlock('form') instanceof AbstractBlock
            || $layout->getChildNames($container->getNameInLayout()) !== [$container->getChildBlock('form')->getNameInLayout()]
        ) {
            throw new ReturnRejected('rma.container', [
                'block' => 'magento_rma_new',
                'children' => $container instanceof AbstractBlock
                    ? implode(',', $layout->getChildNames($container->getNameInLayout())) : '',
            ]);
        }
        $this->checkTabs($layout);
        foreach ($this->eavConfig->getEntityAttributes('rma_item') as $attribute) {
            if ($attribute->getIsUserDefined()) {
                // Magento loads the merchant's item attributes into an "Add Details" form posted with each line.
                throw new ReturnRejected('rma.items.attributes', ['attribute' => (string) $attribute->getAttributeCode()]);
            }
        }
        $form = $container->getChildBlock('form');
        $form->setData('action', $container->getSaveUrl());
        $form->toHtml();
        $dataForm = $form->getForm();
        if (!$dataForm || (string) $dataForm->getId() !== self::FORM_ID || (string) $dataForm->getAction() === ''
            || count($dataForm->getElements()) !== 0
        ) {
            throw new ReturnRejected('rma.form');
        }

        $actions = $this->buttons->translate($layout, $container, self::FORM_ID, $this->urls->getCurrentUrl());
        $details = $this->block($layout, 'request_details');
        $history = $this->block($layout, 'comments_history');
        $confirmation = $this->block($layout, 'return_confirmation');

        return [
            'type' => 'rma-new',
            'documentId' => (int) $order->getId(),
            // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's rendered heading for plain text.
            'heading' => trim(html_entity_decode(strip_tags((string) $container->getHeaderText()), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
            'actions' => $actions,
            'form' => ['id' => self::FORM_ID, 'action' => (string) $dataForm->getAction()],
            'orderLabel' => '#' . $details->getOrderIncrementId(),
            'orderUrl' => (string) $details->getOrderLink(),
            'customer' => (string) $order->getCustomerName(),
            'customerUrl' => (string) ($details->getCustomerLink() ?: ''),
            'email' => (string) $order->getCustomerEmail(),
            'shippingAddress' => $this->address((string) $this->block($layout, 'shipping_address')->getOrderShippingAddress()),
            'returnAddress' => $this->address((string) $this->block($layout, 'return_address')->getReturnAddress()),
            'canConfirm' => (bool) $confirmation->canSendConfirmationEmail(),
            'canSubmit' => in_array('submit', array_column($actions, 'kind'), true),
        ] + $this->lines($layout) + $this->orderItems($layout);
    }

    /**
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
        if ($layout->getChildNames('magento_rma_new_tab_general') !== self::GENERAL) {
            throw new ReturnRejected('rma.general', ['blocks' => implode(',', $layout->getChildNames('magento_rma_new_tab_general'))]);
        }
        if ($layout->getChildNames('magento_rma_new_tab_items') !== ['rma_items_grid', 'order_items_grid']) {
            throw new ReturnRejected('rma.items', ['blocks' => implode(',', $layout->getChildNames('magento_rma_new_tab_items'))]);
        }
    }

    /**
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
     * The columns of a new return line and the fields Magento clones into each one.
     *
     * @throws ReturnRejected
     */
    private function lines(LayoutInterface $layout): array
    {
        $tab = $this->block($layout, 'magento_rma_new_tab_items');
        // The tab's template form; rendering the tab would also render both of its grids.
        $prepare = new \ReflectionMethod($tab, '_prepareForm');
        $prepare->invoke($tab);
        $form = $tab->getForm();
        $elements = [];
        foreach ($form ? $form->getElements() : [] as $fieldset) {
            foreach ($fieldset->getElements() as $element) {
                $elements[(string) $element->getId()] = $element;
            }
        }
        if (array_keys($elements) !== self::FIELDS) {
            throw new ReturnRejected('rma.new.fields', ['fields' => implode(',', array_keys($elements))]);
        }

        $grid = $this->grid($layout, 'rma_items_grid');
        $columns = [];
        foreach ($grid->getColumns() as $id => $column) {
            $columns[(string) $id] = $column;
        }
        if (array_keys($columns) !== self::LINE_COLUMNS) {
            throw new ReturnRejected('rma.new.columns', ['columns' => implode(',', array_keys($columns))]);
        }
        $required = static fn (string $id): bool =>
            in_array('required', preg_split('/\s+/', (string) $columns[$id]->getData('header_css_class')) ?: [], true);

        $fields = [];
        foreach (['reason', 'condition', 'resolution'] as $id) {
            $fields[$id] = [
                'options' => $this->options($elements[$id]),
                'required' => $required($id),
            ];
        }
        $rules = $this->cells->classRules((string) $elements['qty_requested']->getData('class'));
        if ($rules === null || $elements['qty_requested']->getType() !== 'text') {
            throw new ReturnRejected('rma.new.fields', ['field' => 'qty_requested']);
        }
        $fields['qty_requested'] = ['rules' => $rules];
        $fields['reason_other'] = [
            'label' => (string) $elements['reason_other']->getLabel(),
            'maxlength' => (int) $elements['reason_other']->getData('maxlength') ?: 255,
        ];

        return [
            'lineColumns' => array_map(static fn ($column): string => (string) $column->getHeader(), $columns),
            'fields' => $fields,
            'deleteLabel' => (string) $elements['delete_link']->getLabel(),
        ];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function options(AbstractElement $element): array
    {
        $options = [];
        foreach ((array) $element->getValues() as $option) {
            if (!is_array($option) || is_array($option['value'] ?? null)) {
                throw new ReturnRejected('rma.new.fields', ['field' => (string) $element->getId()]);
            }
            $options[] = ['value' => (string) $option['value'], 'label' => (string) $option['label']];
        }
        return $options;
    }

    /**
     * The order items Magento offers for return, with the remaining quantity it shows.
     *
     * @throws ReturnRejected
     */
    private function orderItems(LayoutInterface $layout): array
    {
        $grid = $this->grid($layout, 'order_items_grid');
        $columns = [];
        foreach ($grid->getColumns() as $id => $column) {
            $columns[(string) $id] = $column;
        }
        if (array_keys($columns) !== self::ORDER_COLUMNS) {
            throw new ReturnRejected('rma.new.order_columns', ['columns' => implode(',', array_keys($columns))]);
        }
        $items = [];
        foreach ($grid->getCollection() as $row) {
            $item = ['id' => (string) $row->getId()];
            foreach (['product_name' => 'name', 'sku' => 'sku', 'price' => 'price', 'available_qty' => 'remaining'] as $column => $key) {
                $parts = $this->cells->parse((string) $columns[$column]->getRowField($row));
                if ($parts === null || count($parts) > 1 || ($parts && $parts[0]['type'] !== 'text')) {
                    // A bundle shipped separately asks which of its items to return in a popup.
                    throw new ReturnRejected('rma.new.item', ['column' => $column, 'item' => (int) $row->getId()]);
                }
                $item[$key] = $parts[0]['text'] ?? '';
            }
            $items[] = $item;
        }

        return [
            'orderColumns' => array_map(
                static fn ($column): string => (string) $column->getHeader(),
                array_diff_key($columns, ['select' => true])
            ),
            'orderItems' => $items,
        ];
    }

    /**
     * @throws ReturnRejected
     */
    private function grid(LayoutInterface $layout, string $name): Extended
    {
        $grid = $layout->getBlock($name);
        if (!$grid instanceof Extended || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml') {
            throw new ReturnRejected('rma.items', ['block' => $name]);
        }
        $grid->setTemplate('')->toHtml();
        $grid->setTemplate('Magento_Backend::widget/grid/extended.phtml');
        return $grid;
    }

    private function address(string $html): string
    {
        // phpcs:ignore Magento2.Functions.DiscouragedFunction.Discouraged -- Decode Magento's address markup for plain text.
        $text = html_entity_decode(strip_tags((string) preg_replace('~<br\s*/?>~i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return trim((string) preg_replace(["/[ \t]+/", "/\n\s*\n+/", "/ *\n */"], [' ', "\n", "\n"], $text));
    }
}
