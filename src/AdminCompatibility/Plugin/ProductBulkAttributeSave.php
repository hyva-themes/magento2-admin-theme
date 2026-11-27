<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Plugin;

use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Draft;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Inventory;
use Hyva\AdminCompatibility\Model\ProductBulkAttribute\Selection;
use Hyva\AdminCompatibility\Model\Routing\ProductBulkAttributePage;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Catalog\Controller\Adminhtml\Product\Action\Attribute\Save;
use Magento\Framework\Message\ManagerInterface;
use Magento\InventoryCatalogApi\Model\IsSingleSourceModeInterface;

class ProductBulkAttributeSave
{
    public function __construct(
        private readonly Selection $selection,
        private readonly IsSingleSourceModeInterface $inventoryMode,
        private readonly ManagerInterface $messages,
        private readonly RedirectFactory $redirects,
        private readonly Draft $draft
    ) {
    }

    public function aroundExecute(Save $controller, callable $proceed)
    {
        $request = $controller->getRequest();
        $fingerprint = $request->getPostValue(Selection::PARAM);
        if ($fingerprint === null) {
            return $proceed();
        }
        $ids = $this->selection->getIds();
        $scope = $request->getParam('store', 0);
        if (!$ids || !is_string($fingerprint) || (!is_int($scope) && !is_string($scope)) || !ctype_digit((string) $scope)
            || !hash_equals($this->selection->getFingerprint($ids, (int) $scope), $fingerprint)
        ) {
            $this->messages->addErrorMessage(__('The product selection changed. Select the products again before updating them.'));
            return $this->redirects->create()->setPath('catalog/product/index');
        }
        $back = $this->redirects->create()->setPath(ProductBulkAttributePage::ROUTE . 'edit', ['store' => (int) $scope]);
        $retry = $request->getPostValue(Draft::TOKEN);
        if ($retry !== null && $this->draft->get($retry, $fingerprint) === null) {
            $this->messages->addErrorMessage(__('This bulk update draft changed. Review the settings before saving again.'));
            return $back;
        }
        $data = [];
        foreach (['inventory', 'attributes', 'add_website_ids', 'remove_website_ids'] as $field) {
            $value = $request->getParam($field, []);
            if (!is_array($value) || $value !== $request->getPostValue($field, [])) {
                $this->messages->addErrorMessage(__('The update contained conflicting values. Review the changes and try again.'));
                return $back;
            }
            $data[$field] = $value;
        }
        if (!$this->inventoryMode->execute() && array_intersect(array_keys($data['inventory']), Inventory::SINGLE_SOURCE_FIELDS)) {
            $this->messages->addErrorMessage(__('The available settings changed. Review the bulk update and try again.'));
        } elseif (array_filter($data)) {
            $result = $proceed();
            $this->draft->clear($retry, $fingerprint);
            return $result;
        } else {
            $this->messages->addNoticeMessage(__('Choose at least one change before saving.'));
        }

        return $back;
    }
}
