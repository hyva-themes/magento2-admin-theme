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
use Magento\Backend\Block\Widget\Tab\TabInterface;
use Magento\Backend\Block\Widget\Tabs;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\DataObject;
use Magento\Framework\View\Element\AbstractBlock;
use Magento\Framework\View\LayoutInterface;
use Magento\Sales\Block\Adminhtml\Order\View\Tab\History;
use Magento\Sales\Controller\Adminhtml\Order\CommentsHistory;
use Magento\Sales\Model\Order;

/**
 * The order page's tabs, read from the tabs Magento registers for the order view (sales_order_tabs in
 * sales_order_view.xml and every module's additions).
 *
 * Information always comes first. Magento's own tabs follow in the order of the design (Invoices, Shipments,
 * Credit memos, Comments, Transactions), each only when the order has something to list there. Any other tab a
 * module registers follows in Magento's order whenever Magento would show it: its content is Magento's own (the tab's
 * block, or its AJAX URL loaded into the panel), with a link to the original page for controls that need Magento's
 * scripts.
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
    private const TABS_BLOCK = 'sales_order_tabs';
    private const COMMENTS_TEMPLATE = 'Hyva_AdminCompatibility::order/comments-history.phtml';

    public function __construct(
        private readonly AuthorizationInterface $authorization
    ) {
    }

    /**
     * @param array<string, int> $counts What Magento's own tabs list for this order, by tab ID: invoices, shipments,
     *     credit memos and transactions the admin may see.
     * @param bool $content Whether to render the panels' content (the order overview), or only the tab row.
     * @return list<array{id: string, slug: string, label: string, kind: string, count: ?int, html?: string,
     *     url?: string, original?: string}>
     */
    public function prepare(LayoutInterface $layout, Order $order, array $counts, bool $content = true): array
    {
        $registered = $this->registered($layout);
        $tabs = [
            'order_info' => ['id' => 'order_info', 'slug' => 'information', 'label' => (string) __('Information'),
                'kind' => 'information', 'count' => null],
        ];
        $labels = [
            'order_invoices' => __('Invoices'),
            'order_shipments' => __('Shipments'),
            'order_creditmemos' => __('Credit memos'),
            'order_history' => __('Comments'),
            'order_transactions' => __('Transactions'),
        ];
        foreach ($labels as $id => $label) {
            $tab = $registered[$id] ?? null;
            if ($tab === null || !$this->visible($tab)) {
                continue;
            }
            [$slug, $kind] = self::STOCK[$id];
            $entry = ['id' => $id, 'slug' => $slug, 'label' => (string) $label, 'kind' => $kind];
            if ($id === 'order_history') {
                $comments = $this->comments($tab, $content);
                if ($comments === null) {
                    continue;
                }
                $tabs[$id] = $entry + $comments;
                continue;
            }
            $count = (int) ($counts[$id] ?? 0);
            if ($count > 0) {
                $tabs[$id] = $entry + ['count' => $count];
            }
        }

        $taken = array_column($tabs, 'slug');
        foreach ($registered as $id => $tab) {
            if (isset(self::STOCK[$id]) || !$this->visible($tab)) {
                continue;
            }
            $label = trim(strip_tags((string) ($tab instanceof TabInterface ? $tab->getTabLabel() : $tab->getData('label'))));
            if ($label === '') {
                continue;
            }
            $slug = $this->slug($id, $taken);
            $taken[] = $slug;
            $tabs[$id] = [
                'id' => $id,
                'slug' => $slug,
                'label' => $label,
                'kind' => 'module',
                'count' => null,
                'original' => $this->url($layout, 'sales/order/view', [
                    'order_id' => (int) $order->getId(),
                    'active_tab' => $id,
                    '_query' => [SelectTheme::LEGACY_PARAM => 1],
                ]),
            ] + ($content ? $this->moduleContent($tab) : []);
        }

        return array_values($tabs);
    }

    /**
     * The tabs Magento registered on the order view's tab block, by tab ID, in Magento's order.
     *
     * @return array<string, DataObject>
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
     * @param array<string, DataObject> $tabs
     * @return array<string, DataObject>
     */
    private function ordered(array $tabs): array
    {
        $ordered = array_filter($tabs, static fn (DataObject $tab): bool => !isset($tabs[(string) $tab->getData('after')]));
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

    private function visible(DataObject $tab): bool
    {
        return $tab instanceof TabInterface ? $tab->canShowTab() && !$tab->isHidden() : !$tab->getData('is_hidden');
    }

    /**
     * Magento's Comments History: the count of written comments (on the order and its documents), and its list.
     *
     * @return array{count: int, html?: string}|null Null when there is nothing written, or the tab is not Magento's own.
     */
    private function comments(DataObject $tab, bool $content): ?array
    {
        if (!$tab instanceof History || !$this->authorization->isAllowed(CommentsHistory::ADMIN_RESOURCE)
            || $tab->getTemplate() !== OrderHistoryFragment::STOCK_TEMPLATE
        ) {
            return null;
        }
        $count = 0;
        foreach ((array) $tab->getFullHistory() as $entry) {
            $count += trim(strip_tags((string) ($entry['comment'] ?? ''))) !== '' ? 1 : 0;
        }
        if ($count === 0) {
            return null;
        }
        if (!$content) {
            return ['count' => $count];
        }

        return ['count' => $count, 'html' => (string) $tab->setTemplate(self::COMMENTS_TEMPLATE)->toHtml()];
    }

    /**
     * A module's tab: its AJAX URL (loaded into the panel when opened) or its rendered content.
     *
     * @return array{url?: string, html?: string}
     */
    private function moduleContent(DataObject $tab): array
    {
        $isTab = $tab instanceof TabInterface;
        $url = $isTab ? (method_exists($tab, 'getTabUrl') ? (string) $tab->getTabUrl() : '') : (string) $tab->getData('url');
        $class = $isTab ? (method_exists($tab, 'getTabClass') ? (string) $tab->getTabClass() : '') : (string) $tab->getData('class');
        if ($url !== '' && $url !== '#' && (str_contains(" $class ", ' ajax ') || $tab->getData('skip_generate_content'))) {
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

        return trim($html) === '' && $url !== '' && $url !== '#' ? ['url' => $url] : ['html' => $html];
    }

    /**
     * The panel's hash: the tab ID without Magento's "order_" prefix, in lower case words joined by hyphens.
     *
     * @param string[] $taken
     */
    private function slug(string $id, array $taken): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) preg_replace('/^order_?/i', '', $id))), '-');
        $slug = $slug === '' || in_array($slug, $taken, true) ? 'tab-' . trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($id)), '-') : $slug;

        return $slug;
    }

    private function url(LayoutInterface $layout, string $route, array $params): string
    {
        $block = $layout->getBlock(self::TABS_BLOCK);

        return $block instanceof AbstractBlock ? (string) $block->getUrl($route, $params) : '';
    }
}
