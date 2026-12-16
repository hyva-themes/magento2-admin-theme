<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\BulkInventory\Selection;
use Hyva\AdminCompatibility\Model\BulkInventory\Sources;
use Hyva\AdminCompatibility\Model\Inventory\InventorySources;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogAdminUi\Controller\Adminhtml\Inventory\BulkTransferPost;
use Magento\InventoryCatalogAdminUi\Controller\Adminhtml\Source\BulkAssignPost;
use Magento\InventoryCatalogAdminUi\Controller\Adminhtml\Source\BulkUnassignPost;
use Magento\InventoryCatalogAdminUi\ViewModel\SourcesSelection;

class BulkInventorySave
{
    public function __construct(
        private readonly Selection $selection,
        private readonly Sources $sources,
        private readonly InventorySources $inventory,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects
    ) {
    }

    public function aroundExecute(BulkAssignPost|BulkUnassignPost|BulkTransferPost $controller, callable $proceed)
    {
        $request = $controller->getRequest();
        $intent = $request instanceof Http ? $request->getPostValue(Selection::PARAM) : null;
        if ($intent === null) {
            return $proceed();
        }
        $mode = match (true) {
            $controller instanceof BulkTransferPost => 'transfer',
            $controller instanceof BulkUnassignPost => 'unassign',
            default => 'assign',
        };
        if (!$this->selection->matches($intent, $mode, $this->selection->getSkus())) {
            $this->messages->addErrorMessage(__('The inventory selection changed or was already submitted. Select the products again.'));
        } elseif ($this->valid($mode, $request)) {
            $this->selection->consume();
            return $proceed();
        } else {
            $this->messages->addErrorMessage(__('The available inventory sources changed or the selection was invalid. Select the products again.'));
        }

        return $this->redirects->create()->setPath('catalog/product/index');
    }

    private function valid(string $mode, Http $request): bool
    {
        try {
            $choices = $this->sources->getChoices($this->inventory->get(SourcesSelection::class), $mode);
        } catch (\Throwable) {
            return false;
        }
        if ($mode === 'transfer') {
            $origin = $request->getPostValue('origin_source');
            $destination = $request->getPostValue('destination_source');
            $unassign = $request->getPostValue('unassign_origin_source');
            return $request->getParam('origin_source') === $origin && $request->getParam('destination_source') === $destination
                && $request->getParam('unassign_origin_source') === $unassign && in_array($unassign, [null, '1'], true)
                && $origin !== $destination && in_array($origin, array_column($choices['origin'], 'value'), true)
                && in_array($destination, array_column($choices['destination'], 'value'), true);
        }
        $codes = $request->getPostValue('sources');
        return is_array($codes) && $codes && $request->getParam('sources') === $codes
            && !array_filter($codes, static fn ($code): bool => !is_string($code))
            && !array_diff($codes, array_column($choices['sources'], 'value'));
    }
}
