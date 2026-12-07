<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Rma;

use Hyva\AdminCompatibility\Model\Grid\DiscoveredListing;
use Hyva\AdminCompatibility\Model\Grid\LegacyGrid;
use Hyva\AdminCompatibility\Model\Grid\LegacyLayout;
use Hyva\AdminCompatibility\Model\Grid\ListingCompanions;
use Hyva\AdminCompatibility\Model\Grid\UiBookmarks;
use Magento\Backend\Block\Widget\Grid;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Interception\InterceptorInterface;
use Magento\Framework\View\Element\AbstractBlock;

/**
 * The New Return order picker (rma/chooseorder): Magento's order grid, nested in the "Create New RMA" form
 * container, read with the legacy grid translation and shown as the discovered native grid. Each row opens
 * Magento's own New Return page for that order.
 */
class ReturnOrders
{
    private const CONTAINER = 'Magento\\Rma\\Block\\Adminhtml\\Rma\\Create';
    /** Block name => [class, the only child it renders] down from the form container to the grid. */
    private const CHAIN = [
        'rma_create' => [self::CONTAINER, 'form'],
        'form' => ['Magento\\Rma\\Block\\Adminhtml\\Rma\\Create\\Form', 'rma_create_order'],
        'rma_create_order' => ['Magento\\Rma\\Block\\Adminhtml\\Rma\\Create\\Order', 'grid'],
        'grid' => ['Magento\\Rma\\Block\\Adminhtml\\Rma\\Create\\Order\\Grid', null],
    ];
    /** The listing's name for its presentation (di.xml) and layout handles: the stock grid's own HTML id. */
    public const COMPONENT = 'magento_rma_rma_create_order_grid';
    private const GRID_QUERY = ['search', 'filters', 'sorting', 'paging', 'grid_reset', UiBookmarks::VIEW, UiBookmarks::COLUMNS];

    public function __construct(
        private readonly LegacyGrid $grids,
        private readonly ListingCompanions $companions,
        private readonly DiscoveredListing $listing
    ) {
    }

    /**
     * @throws ReturnRejected
     */
    public function prepare(LegacyLayout $layout, Http $request): array
    {
        $params = $request->getUserParams();
        unset($params['key']);
        $customer = $params['customer_id'] ?? null;
        unset($params['customer_id']);
        // The grid lists every order; NewAction passes the customer along, and the grid's own links keep it.
        if ($params || ($customer !== null && !ctype_digit((string) $customer))
            || array_diff(array_keys($request->getQuery()->toArray()), self::GRID_QUERY)
            || !in_array($request->getParam('search'), [null, ''], true)
        ) {
            throw new ReturnRejected('rma.chooseorder.parameters');
        }

        if ($layout->getChildNames('content') !== ['rma_create']) {
            throw new ReturnRejected('rma.chooseorder.layout', ['children' => $layout->getChildNames('content')]);
        }
        $grid = null;
        foreach (self::CHAIN as $name => [$class, $child]) {
            $block = $layout->getBlock($name);
            $children = $layout->getChildNames($name);
            // The grid's own children (its filter and export buttons) are read by the grid translation.
            if (!$block instanceof AbstractBlock || $this->className($block) !== $class
                || ($child !== null && $children !== [$child])
            ) {
                throw new ReturnRejected('rma.chooseorder.layout', ['block' => $name, 'children' => $children]);
            }
            $grid = $block;
        }
        if (!$grid instanceof Grid\Extended || $grid->getUseAjax() || $grid->getId() !== self::COMPONENT) {
            throw new ReturnRejected('rma.chooseorder.grid');
        }

        $buttons = $this->companions->toolbarButtons($layout, null, 'rma_create');
        if ($buttons === null) {
            throw new ReturnRejected('rma.button', ['block' => 'rma_create']);
        }
        $routeParams = $customer !== null ? ['customer_id' => (string) $customer] : [];
        $prepared = $this->grids->prepare($grid, $request, $routeParams);
        if ($prepared === null) {
            throw new ReturnRejected('rma.chooseorder.grid');
        }

        $this->listing->prepare(self::COMPONENT, $prepared + ['routeParams' => $routeParams], [
            'replaced' => ['rma_create', ...$layout->getChildNames('page.actions.toolbar')],
            'buttons' => $buttons, 'before' => [], 'after' => [],
        ]);

        return ['component' => self::COMPONENT];
    }

    private function className(AbstractBlock $block): string
    {
        return $block instanceof InterceptorInterface ? (string) get_parent_class($block) : $block::class;
    }
}
