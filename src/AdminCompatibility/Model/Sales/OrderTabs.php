<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Sales;

use Hyva\AdminCompatibility\Plugin\OrderHistoryFragment;
use Hyva\AdminFoundation\Plugin\SelectTheme;
use Magento\Backend\Block\Widget\Grid;
use Magento\Backend\Block\Widget\Tab\TabInterface;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\Registry;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\History;
use Magento\Sales\Controller\Adminhtml\Order\CommentsHistory;
use Magento\Sales\Model\Order;

/**
 * The order page's tabs, read from the tabs Magento registers for the order view (sales_order_tabs in
 * sales_order_view.xml and every module's additions).
 *
 * Information always comes first. Magento's own tabs follow in Magento's order (Invoices, Credit memos, Shipments,
 * Comments history), each with its count, even when it has nothing to list yet (its panel says so and offers the
 * next step); Transactions follows only when the payment has some. Any other tab a module registers follows in
 * Magento's order whenever Magento would show it: its content is Magento's own (the tab's block, or its AJAX URL
 * loaded into the panel), with a link to Magento's page in the compatibility shell for controls that need Magento's
 * scripts. A tab that is a grid (Adobe Commerce's Returns) opens as the order's list of its records
 * (?active_tab=order_rma), read by the grid translation like the document lists (OrderPage).
 *
 * None of these links leave Hyvä Admin: the original admin (hyva_admin_legacy=1) is only for the admin who asks for
 * it (the footer's Original Magento page).
 *
 * The invoice, shipment and credit memo pages show the same row (forDocument()) with their own tab current.
 */
class OrderTabs
{
    /** Magento's tab ID => the panel's hash (#invoices) and its kind. */
    private const STOCK = [
        'order_info' => ['information', 'information'],
        'order_invoices' => ['invoices', 'invoice'],
        'order_shipments' => ['shipments', 'shipment'],
        'order_creditmemos' => ['credit-memos', 'creditmemo'],
        'order_history' => ['comments', 'comments'],
        'order_transactions' => ['transactions', 'transactions'],
    ];
    /** The ACL resource that lists a document tab's records: without it the tab is left out. */
    private const LIST_RESOURCES = [
        'order_invoices' => 'Magento_Sales::sales_invoice',
        'order_shipments' => 'Magento_Sales::shipment',
        'order_creditmemos' => 'Magento_Sales::sales_creditmemo',
        'order_history' => CommentsHistory::ADMIN_RESOURCE,
    ];
    private const TABS_BLOCK = 'sales_order_tabs';

    /**
     * Takes the ACL check for the Comments tab and the registry its block reads the order from.
     *
     * @param AuthorizationInterface $authorization
     * @param Registry $registry
     */
    public function __construct(
        private readonly AuthorizationInterface $authorization,
        private readonly Registry $registry
    ) {
    }

    /**
     * The order page's tabs: Information, Magento's own tabs with their counts, then other modules' tabs.
     *
     * @param LayoutInterface $layout
     * @param Order $order
     * @param array<string,int> $counts What Magento's own tabs list for this order, by tab ID: invoices, shipments,
     *     credit memos and transactions the admin may see.
     * @param bool $content Whether to render the panels' content (the order overview), or only the tab row.
     * @return list<array<string,mixed>> Each with id, slug, label, kind and count (int or null), and optionally
     *     html, url, original and href.
     */
    public function prepare(
        LayoutInterface $layout,
        Order $order,
        array $counts,
        bool $content = true
    ): array {
        $registered = $this->registered($layout);
        $tabs = [
            'order_info' => ['id' => 'order_info', 'slug' => 'information', 'label' => (string) __('Information'),
                'kind' => 'information', 'count' => null],
        ];
        foreach ($this->labels() as $id => $label) {
            $tab = $registered[$id] ?? null;
            if ($tab === null || !$this->visible($tab) || !$this->listable($id)) {
                continue;
            }
            [$slug, $kind] = self::STOCK[$id];
            $entry = ['id' => $id, 'slug' => $slug, 'label' => (string) $label, 'kind' => $kind];
            if ($id === 'order_history') {
                $comments = $this->comments($tab);
                if ($comments === null) {
                    continue;
                }
                $tabs[$id] = $entry + $comments;
                continue;
            }
            $count = (int) ($counts[$id] ?? 0);
            if ($count > 0 || $id !== 'order_transactions') {
                $tabs[$id] = $entry + ['count' => $count];
            }
        }

        $taken = array_column($tabs, 'slug');
        foreach ($registered as $id => $tab) {
            if (isset(self::STOCK[$id]) || !$this->visible($tab)) {
                continue;
            }
            $label = trim(strip_tags((string) (
                $tab instanceof TabInterface ? $tab->getTabLabel() : $tab->getData('label')
            )));
            if ($label === '') {
                continue;
            }
            $slug = $this->slug($id, $taken);
            $taken[] = $slug;
            $params = ['order_id' => (int) $order->getId(), 'active_tab' => $id];
            if ($tab instanceof Grid) {
                $tabs[$id] = [
                    'id' => $id,
                    'slug' => $slug,
                    'label' => $label,
                    'kind' => 'module',
                    'count' => null,
                    'href' => $this->url($layout, 'sales/order/view', $params),
                ];
                continue;
            }
            $original = $this->url($layout, 'sales/order/view', $params + [
                '_query' => [SelectTheme::COMPATIBILITY_PARAM => 1],
            ]);
            $tabs[$id] = [
                'id' => $id,
                'slug' => $slug,
                'label' => $label,
                'kind' => 'module',
                'count' => null,
                'original' => $original,
            ] + ($content ? $this->moduleContent($tab, $original) : []);
        }

        return array_values($tabs);
    }

    /**
     * Another module's tab that is a grid, by its tab ID, with its label: the order's list of its records.
     *
     * @param LayoutInterface $layout
     * @param string $id
     * @return array{grid:Grid,label:string}|null Null for Magento's own tabs, a tab Magento would not show, or one
     *     that is not a grid.
     */
    public function moduleGrid(LayoutInterface $layout, string $id): ?array
    {
        $tab = isset(self::STOCK[$id]) ? null : ($this->registered($layout)[$id] ?? null);
        if (!$tab instanceof Grid || !$this->visible($tab)) {
            return null;
        }
        $label = trim(strip_tags((string) (
            $tab instanceof TabInterface ? $tab->getTabLabel() : $tab->getData('label')
        )));

        return $label === '' ? null : ['grid' => $tab, 'label' => $label];
    }

    /**
     * The order's tab row on one of its documents' pages (invoice, shipment, credit memo).
     *
     * Magento's own tabs, each a link. Information goes to the order; a tab with one record to that record's page;
     * any other to the order with that tab open (#shipments), which is also where the current tab leads when the
     * order has several of its kind.
     *
     * @param LayoutInterface $layout
     * @param Order $order
     * @param array<string,int> $counts What Magento's own tabs list for this order, by tab ID.
     * @param array<string,string> $links By tab ID, the page of a tab's only record.
     * @param string $current The tab of this document (order_invoices…), selected even if the admin may not list it.
     * @param string $orderUrl The order page, or '' when the admin may not open it.
     * @return list<array<string,mixed>> Each with id, slug, label, kind, count, href and current; empty when the
     *     admin may not open the order.
     */
    public function forDocument(
        LayoutInterface $layout,
        Order $order,
        array $counts,
        array $links,
        string $current,
        string $orderUrl
    ): array {
        if ($orderUrl === '') {
            return [];
        }
        $tabs = [[
            'id' => 'order_info', 'slug' => 'information', 'label' => (string) __('Information'),
            'kind' => 'information', 'count' => null, 'href' => $orderUrl, 'current' => false,
        ]];
        foreach ($this->labels() as $id => $label) {
            [$slug, $kind] = self::STOCK[$id];
            if (!$this->listable($id) && $id !== $current) {
                continue;
            }
            $count = $id === 'order_history' ? $this->writtenComments($layout, $order) : (int) ($counts[$id] ?? 0);
            if ($count < 1 && $id === 'order_transactions') {
                continue;
            }
            if ($id === $current) {
                $count = max(1, $count);
            }
            $tabs[] = [
                'id' => $id, 'slug' => $slug, 'label' => (string) $label, 'kind' => $kind,
                'count' => $count,
                'href' => $count === 1 && isset($links[$id]) ? $links[$id] : $orderUrl . '#' . $slug,
                'current' => $id === $current,
            ];
        }

        return $tabs;
    }

    /**
     * The labels of Magento's own tabs after Information, by tab ID, in the design's order.
     *
     * @return array<string,\Magento\Framework\Phrase>
     */
    private function labels(): array
    {
        return [
            'order_invoices' => __('Invoices'),
            'order_creditmemos' => __('Credit memos'),
            'order_shipments' => __('Shipments'),
            'order_history' => __('Comments history'),
            'order_transactions' => __('Transactions'),
        ];
    }

    /**
     * The number of written comments Magento's Comments History lists for the order, outside the order page.
     *
     * On the order page its block reads the order from the registry.
     *
     * @param LayoutInterface $layout
     * @param Order $order
     * @return int
     */
    private function writtenComments(LayoutInterface $layout, Order $order): int
    {
        if (!$this->authorization->isAllowed(CommentsHistory::ADMIN_RESOURCE)) {
            return 0;
        }
        $registered = $this->registry->registry('current_order');
        if ($registered !== null && $registered !== $order) {
            return 0;
        }
        if ($registered === null) {
            $this->registry->register('current_order', $order);
        }
        try {
            $history = $layout->createBlock(History::class);

            return $this->countWritten((array) $history->getFullHistory());
        } finally {
            if ($registered === null) {
                $this->registry->unregister('current_order');
            }
        }
    }

    /**
     * The number of history entries with a comment that has text.
     *
     * @param array<int,array<string,mixed>> $history
     * @return int
     */
    private function countWritten(array $history): int
    {
        $count = 0;
        foreach ($history as $entry) {
            $count += trim(strip_tags((string) ($entry['comment'] ?? ''))) !== '' ? 1 : 0;
        }

        return $count;
    }

    /**
     * The tabs Magento registered on the order view's tab block, by tab ID, in Magento's order.
     *
     * @param LayoutInterface $layout
     * @return array<string,DataObject>
     */
    private function registered(LayoutInterface $layout): array
    {
        $block = $layout->getBlock(self::TABS_BLOCK);
        if (!$block instanceof Tabs) {
            return [];
        }
        // Tabs keeps what addTab() registered in a protected list; rendering it would render every tab's content.
        $entries = (array) (new \ReflectionProperty(Tabs::class, '_tabs'))->getValue($block);
        $tabs = [];
        foreach ($entries as $id => $tab) {
            if (is_string($id) && $tab instanceof DataObject) {
                $tabs[$id] = $tab;
            }
        }

        return $this->ordered($tabs);
    }

    /**
     * Magento's order: as registered, with a tab registered "after" another one moved behind it.
     *
     * @param array<string,DataObject> $tabs
     * @return array<string,DataObject>
     */
    private function ordered(array $tabs): array
    {
        $ordered = array_filter(
            $tabs,
            static fn (DataObject $tab): bool => !isset($tabs[(string) $tab->getData('after')])
        );
        $moved = array_diff_key($tabs, $ordered);
        // A chain (b after a, c after b) settles in as many passes as it is long.
        for ($pass = count($moved); $moved && $pass > 0; $pass--) {
            foreach ($moved as $id => $tab) {
                $after = (string) $tab->getData('after');
                if (!isset($ordered[$after])) {
                    continue;
                }
                $position = (int) array_search($after, array_keys($ordered), true) + 1;
                $ordered = array_slice($ordered, 0, $position, true) + [$id => $tab]
                    + array_slice($ordered, $position, null, true);
                unset($moved[$id]);
            }
        }

        return $ordered + $moved;
    }

    /**
     * Whether the admin may list what a tab of Magento's lists (transactions: whether the payment has some).
     *
     * @param string $id
     * @return bool
     */
    private function listable(string $id): bool
    {
        return !isset(self::LIST_RESOURCES[$id]) || $this->authorization->isAllowed(self::LIST_RESOURCES[$id]);
    }

    /**
     * Whether Magento would show the tab.
     *
     * @param DataObject $tab
     * @return bool
     */
    private function visible(DataObject $tab): bool
    {
        return $tab instanceof TabInterface ? $tab->canShowTab() && !$tab->isHidden() : !$tab->getData('is_hidden');
    }

    /**
     * Magento's Comments History: the count of written comments (on the order and its documents). Its panel on the
     * order page is the order's activity: the note form and every event, notes on the documents included.
     *
     * @param DataObject $tab
     * @return array{count:int}|null Null when the admin may not see it, or the tab is not Magento's own.
     */
    private function comments(DataObject $tab): ?array
    {
        if (!$tab instanceof History || !$this->authorization->isAllowed(CommentsHistory::ADMIN_RESOURCE)
            || $tab->getTemplate() !== OrderHistoryFragment::STOCK_TEMPLATE
        ) {
            return null;
        }

        return ['count' => $this->countWritten((array) $tab->getFullHistory())];
    }

    /**
     * A module's tab: its AJAX URL (loaded into the panel when opened) or its rendered content.
     *
     * Content that runs Magento's scripts (an inline script, a RequireJS widget) cannot work on this page, so the tab
     * links to Magento's order page in the compatibility shell with that tab open instead.
     *
     * @param DataObject $tab
     * @param string $original Magento's order page with this tab open, in the compatibility shell.
     * @return array{url?:string,html?:string,href?:string}
     */
    private function moduleContent(DataObject $tab, string $original): array
    {
        $isTab = $tab instanceof TabInterface;
        $url = $isTab
            ? (method_exists($tab, 'getTabUrl') ? (string) $tab->getTabUrl() : '')
            : (string) $tab->getData('url');
        $class = $isTab
            ? (method_exists($tab, 'getTabClass') ? (string) $tab->getTabClass() : '')
            : (string) $tab->getData('class');
        if ($url !== '' && $url !== '#'
            && (str_contains(" $class ", ' ajax ') || $tab->getData('skip_generate_content'))
        ) {
            return ['url' => $url];
        }
        if ($tab->getData('skip_generate_content')) {
            return [];
        }
        try {
            $html = $isTab && $tab instanceof AbstractBlock ? $tab->toHtml() : (string) $tab->getData('content');
        } catch (\Throwable) {
            return [];
        }

        if (preg_match('~<script\b|\bdata-mage-init\s*=~i', $html)) {
            return ['href' => $original];
        }

        return trim($html) === '' && $url !== '' && $url !== '#' ? ['url' => $url] : ['html' => $html];
    }

    /**
     * The panel's hash: the tab ID without Magento's "order_" prefix, in lower case words joined by hyphens.
     *
     * @param string $id
     * @param string[] $taken
     * @return string
     */
    private function slug(string $id, array $taken): string
    {
        $slug = trim(
            (string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) preg_replace('/^order_?/i', '', $id))),
            '-'
        );
        $slug = $slug === '' || in_array($slug, $taken, true)
            ? 'tab-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($id)), '-')
            : $slug;

        return $slug;
    }

    /**
     * An admin URL built by the order's tab block, or '' without that block.
     *
     * @param LayoutInterface $layout
     * @param string $route
     * @param array<string,mixed> $params
     * @return string
     */
    private function url(LayoutInterface $layout, string $route, array $params): string
    {
        $block = $layout->getBlock(self::TABS_BLOCK);

        return $block instanceof AbstractBlock ? (string) $block->getUrl($route, $params) : '';
    }
}
