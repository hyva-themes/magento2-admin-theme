<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\RuleForm;

use Hyva\AdminFoundation\Model\StockClass;
use Magento\Catalog\Block\Adminhtml\Category\Checkboxes\Tree;
use Magento\Catalog\Model\Category;
use Magento\CatalogRule\Controller\Adminhtml\Promo\Widget\Chooser;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\View\LayoutFactory;

class PromoCategoryChoices
{
    private const PAGE_SIZE = 20;
    private const REQUEST_PARAM = 'hyva_admin_promo_categories';
    private const FORMS = [
        'pagebuilder_products_form_condition_source',
        'pagebuilder_products_carousel_form_condition_source',
    ];

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization,
        private readonly JsonFactory $json
    ) {
    }

    public function aroundExecute(Chooser $action, callable $proceed): mixed
    {
        $request = $action->getRequest();
        if (!$request instanceof Http || $request->getQueryValue(self::REQUEST_PARAM) !== '1') {
            return $proceed();
        }

        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!$request->isGet()) {
            return $result->setHttpResponseCode(405)->setData([]);
        }
        if (!$this->authorization->isAllowed($action::ADMIN_RESOURCE)) {
            return $result->setHttpResponseCode(403)->setData([]);
        }
        $term = $request->getQueryValue('searchKey', '');
        $page = $request->getQueryValue('page', '1');
        if ($request->getUserParam('attribute') !== 'category_ids'
            || !in_array($request->getUserParam('form'), self::FORMS, true)
            || !in_array($request->getParam('store'), [null, 0, '0'], true)
            || !is_string($term) || strlen($term) > 255
            || !is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)
        ) {
            return $result->setHttpResponseCode(400)->setData([]);
        }

        $tree = $this->layouts->create()->createBlock(Tree::class, 'promo_widget_chooser_category_ids');
        if (!StockClass::is($tree, Tree::class)
            || $tree->getTemplate() !== 'Magento_Catalog::catalog/category/checkboxes/tree.phtml'
        ) {
            return $result->setHttpResponseCode(422)->setData([]);
        }

        return $result->setData($this->choices($tree, trim($term), (int) $page));
    }

    private function choices(Tree $tree, string $term, int $page): array
    {
        $collection = $tree->getCategoryCollection()
            ->addAttributeToFilter('path', ['like' => Category::TREE_ROOT_ID . '/%']);
        if ($term !== '') {
            $filters = [['attribute' => 'name', 'like' => '%' . $term . '%']];
            if (preg_match('/\A[1-9][0-9]{0,9}\z/', $term)) {
                $filters[] = ['attribute' => 'entity_id', 'eq' => $term];
            }
            $collection->addAttributeToFilter($filters);
        }
        $total = (int) $collection->getSize();
        if ($page > (int) ceil($total / self::PAGE_SIZE)) {
            return ['options' => [], 'total' => $total];
        }

        $items = $collection->addAttributeToSort('path')->setPageSize(self::PAGE_SIZE)->setCurPage($page)->getItems();
        $parentIds = [];
        foreach ($items as $item) {
            array_push($parentIds, ...array_slice($item->getPathIds(), 1, -1));
        }
        $names = [];
        if ($parentIds) {
            $parents = $tree->unsetData('category_collection')->getCategoryCollection()->addIdFilter(array_unique($parentIds));
            foreach ($parents as $parent) {
                $names[$parent->getId()] = (string) $parent->getName();
            }
        }

        $options = [];
        foreach ($items as $item) {
            $path = array_slice($item->getPathIds(), 1, -1);
            $labels = array_filter(array_map(static fn ($id): string => $names[$id] ?? '', $path));
            $labels[] = (string) $item->getName();
            $label = implode(' › ', $labels);
            $options[] = [
                'label' => $item->getIsActive() ? $label : (string) __('%1 (Inactive)', $label),
                'path' => (string) $item->getId(),
            ];
        }

        return ['options' => $options, 'total' => $total];
    }
}
