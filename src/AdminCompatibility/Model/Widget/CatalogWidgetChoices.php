<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Widget;

use Magento\Catalog\Block\Adminhtml\Category\Widget\Chooser as CategoryChooser;
use Magento\Catalog\Block\Adminhtml\Product\Widget\Chooser as ProductChooser;
use Magento\Catalog\Controller\Adminhtml\Category\Widget\Chooser as CategoryAction;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\View\LayoutFactory;
use Magento\Widget\Block\Adminhtml\Widget\Catalog\Category\Chooser as PlacementCategoryChooser;
use Magento\Widget\Controller\Adminhtml\Widget\Instance;

class CatalogWidgetChoices
{
    private const PAGE_SIZE = 20;
    private const ID = '[1-9][0-9]{0,9}';

    public function __construct(
        private readonly Http $request,
        private readonly LayoutFactory $layouts,
        private readonly AuthorizationInterface $authorization,
        private readonly Type $productTypes
    ) {
    }

    public function read(string $kind, bool $placement = false): ?array
    {
        $title = $this->request->getParam('title', '');
        $sku = $this->request->getParam('identifier', '');
        $page = $this->request->getParam('choice_page', '1');
        $category = $this->request->getParam('category', '');
        $categoryChoices = $this->request->getParam('category_choices', '');
        if (!$this->allowed($kind, $placement) || !is_string($title) || strlen($title) > 255
            || !is_string($sku) || strlen($sku) > 255 || !is_string($page) || !preg_match('/\A[1-9][0-9]{0,6}\z/', $page)
            || !is_string($category) || ($category !== '' && !preg_match('/\A' . self::ID . '\z/', $category))
            || !in_array($categoryChoices, ['', '1'], true)
        ) {
            return null;
        }
        if ($placement && $kind === 'category') {
            $anchor = $this->request->getParam('is_anchor_only');
            return in_array($anchor, ['0', '1'], true)
                ? $this->categories(trim($title), (int) $page, anchorOnly: $anchor === '1') : null;
        }
        if ($placement) {
            $type = $this->request->getParam('product_type_id', '');
            if (!is_string($type) || ($type !== '' && !isset($this->productTypes->getTypes()[$type]))) {
                return null;
            }
            return $this->products(['chooser_name' => trim($title), 'chooser_sku' => trim($sku)], (int) $page, type: $type);
        }
        if ($kind === 'category' || $categoryChoices === '1') {
            return $this->categories(trim($title), (int) $page);
        }

        $selectedCategory = $category !== '' ? $this->category($category) : null;
        if ($category !== '' && !$selectedCategory) {
            return ['items' => [], 'pages' => 1];
        }
        return $this->products(['chooser_name' => trim($title), 'chooser_sku' => trim($sku)], (int) $page, $selectedCategory);
    }

    public function selected(string $kind, string $value): ?array
    {
        if (!$this->allowed($kind)) {
            return null;
        }
        if ($value === '') {
            return [];
        }
        $suffix = $kind === 'product' ? '(?:/(' . self::ID . '))?' : '';
        if (!preg_match('~\A' . $kind . '/(' . self::ID . ')' . $suffix . '\z~', $value, $ids)) {
            return null;
        }
        $id = $ids[1];
        if ($kind === 'category') {
            $item = $this->category($id);
            if ($item === null) {
                return null;
            }
            return $item ?: $this->missing($id, $value);
        }

        $category = isset($ids[2]) ? $this->category($ids[2]) : [];
        if ($category === null || ($results = $this->products(['entity_id' => $id], 1)) === null) {
            return null;
        }
        foreach ($results['items'] as $item) {
            if ($item['id'] === $id) {
                return ['value' => $value, 'context' => $category['title'] ?? ''] + $item;
            }
        }
        return $this->missing($id, $value);
    }

    private function products(array $filter, int $page, ?array $category = null, ?string $type = null): ?array
    {
        $grid = $this->layouts->create()->createBlock(ProductChooser::class, 'hyva.admin.widget.product.chooser', [
            'data' => [
                'id' => 'hyva-widget-product', 'category_id' => (int) ($category['id'] ?? 0),
                'use_massaction' => $type !== null, 'product_type_id' => $type,
            ],
        ]);
        if (!in_array($grid::class, [ProductChooser::class, ProductChooser::class . '\\Interceptor'], true)
            || $grid->getTemplate() !== 'Magento_Backend::widget/grid/extended.phtml'
        ) {
            return null;
        }
        $params = [
            $grid->getVarNameFilter() => $filter,
            $grid->getVarNameLimit() => self::PAGE_SIZE,
            $grid->getVarNamePage() => $page,
            $grid->getVarNameSort() => 'entity_id',
            $grid->getVarNameDir() => 'asc',
        ];
        $original = array_intersect_key($this->request->getUserParams(), $params) + array_fill_keys(array_keys($params), null);
        try {
            $this->request->setParams($params);
            $grid->setTemplate('')->toHtml();
            $collection = $grid->getCollection();
            $items = [];
            foreach ($collection->getItems() as $item) {
                $id = (string) $item->getId();
                $items[] = [
                    'id' => $id,
                    'value' => 'product/' . $id . ($category ? '/' . $category['id'] : ''),
                    'title' => (string) $item->getName(),
                    'identifier' => (string) $item->getSku(),
                    'context' => $category['title'] ?? '',
                ];
            }
            return ['items' => $items, 'pages' => $this->pages((int) $collection->getSize())];
        } finally {
            $this->request->setParams($original);
        }
    }

    private function categories(string $title, int $page, ?string $id = null, ?bool $anchorOnly = null): ?array
    {
        $collection = $this->categoryCollection($anchorOnly !== null);
        if ($collection === null) {
            return null;
        }
        if ($id !== null) {
            $collection->addIdFilter($id);
        }
        if ($title !== '') {
            $collection->addAttributeToFilter('name', ['like' => '%' . $title . '%']);
        }
        if ($anchorOnly === true) {
            $collection->addAttributeToFilter([
                ['attribute' => 'is_anchor', 'eq' => 1], ['attribute' => 'is_anchor', 'null' => true],
            ], null, 'left');
        } elseif ($anchorOnly === false) {
            $collection->addAttributeToFilter('is_anchor', ['eq' => 0]);
        }
        $collection->addAttributeToFilter('path', ['like' => Category::TREE_ROOT_ID . '/%'])
            ->addAttributeToSort('path')
            ->setPageSize(self::PAGE_SIZE)->setCurPage($page);
        $items = [];
        $parentIds = [];
        foreach ($collection->getItems() as $category) {
            $id = (string) $category->getId();
            $parents = array_slice(explode('/', (string) $category->getPath()), 1, -1);
            array_push($parentIds, ...$parents);
            $items[] = [
                'id' => $id, 'value' => 'category/' . $id, 'title' => (string) $category->getName(),
                'enabled' => (bool) $category->getIsActive(), 'parents' => $parents,
            ];
        }
        $names = [];
        if ($parentIds) {
            $parentCollection = $this->categoryCollection($anchorOnly !== null);
            if ($parentCollection === null) {
                return null;
            }
            foreach ($parentCollection->addIdFilter(array_values(array_unique($parentIds))) as $parent) {
                $names[(string) $parent->getId()] = (string) $parent->getName();
            }
        }
        foreach ($items as &$item) {
            $item['identifier'] = implode(' › ', array_filter(array_map(static fn (string $parent): string =>
                $names[$parent] ?? '', $item['parents'])));
            unset($item['parents']);
        }
        unset($item);
        return ['items' => $items, 'pages' => $this->pages((int) $collection->getSize())];
    }

    private function categoryCollection(bool $placement = false): ?Collection
    {
        $class = $placement ? PlacementCategoryChooser::class : CategoryChooser::class;
        $tree = $this->layouts->create()->createBlock($class, 'hyva.admin.widget.category.chooser');
        if (!in_array($tree::class, [$class, $class . '\\Interceptor'], true)
            || $tree->getTemplate() !== 'Magento_Catalog::catalog/category/widget/tree.phtml'
        ) {
            return null;
        }
        return $tree->getCategoryCollection();
    }

    private function category(string $id): ?array
    {
        $result = $this->categories('', 1, $id);
        return $result === null ? null : ($result['items'][0] ?? []);
    }

    private function allowed(string $kind, bool $placement = false): bool
    {
        return in_array($kind, ['product', 'category'], true)
            && $this->authorization->isAllowed(Instance::ADMIN_RESOURCE)
            && ($placement || $kind !== 'category' || $this->authorization->isAllowed(CategoryAction::ADMIN_RESOURCE));
    }

    private function pages(int $total): int
    {
        return max(1, (int) ceil($total / self::PAGE_SIZE));
    }

    private function missing(string $id, string $value): array
    {
        return ['id' => $id, 'value' => $value, 'title' => (string) __('Unavailable'), 'identifier' => '', 'enabled' => false];
    }
}
