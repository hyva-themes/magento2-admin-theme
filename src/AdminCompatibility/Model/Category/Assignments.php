<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Block\Adminhtml\Category\AssignProducts;
use Magento\Catalog\Block\Adminhtml\Category\Tab\Product;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\LayoutFactory;
use Magento\Ui\Component\Container;
use Magento\Ui\Component\HtmlContent;

class Assignments
{
    private const TEMPLATES = [
        'Magento_Catalog::catalog/category/edit/assign_products.phtml',
    ];
    private const COLUMNS = [
        'in_category' => ['checkbox', 'entity_id'],
        'entity_id' => ['text', 'entity_id'],
        'name' => ['text', 'name'],
        'sku' => ['text', 'sku'],
        'visibility' => ['options', 'visibility'],
        'status' => ['options', 'status'],
        'price' => ['currency', 'price'],
        'position' => ['number', 'position'],
    ];
    private const PAGE_SIZE = 20;
    private const MAX_ASSIGNMENTS = 10000;

    public function __construct(
        private readonly LayoutFactory $layouts,
        private readonly CollectionFactory $collections,
        private readonly array $additionalTemplates = []
    ) {
    }

    public function supports(array $section): bool
    {
        $containers = $section['children'] ?? [];
        $container = $containers['assign_products_container'] ?? [];
        $children = $container['children'] ?? [];
        $content = $children['html_content'] ?? [];
        $args = $content['arguments'] ?? [];
        $block = $args['block'] ?? [];
        $config = $container['arguments']['data']['config'] ?? [];
        if (array_keys($containers) !== ['assign_products_container'] || array_keys($children) !== ['html_content']
            || ($container['attributes']['class'] ?? null) !== Container::class || ($config['component'] ?? null) !== 'uiComponent'
            || array_diff(array_keys($config), ['component', 'sortOrder'])
            || ($content['attributes']['class'] ?? null) !== HtmlContent::class || !empty($content['children'])
            || ($args['data']['config'] ?? null) !== ['component' => 'Magento_Ui/js/form/components/html']
            || ($block['name'] ?? null) !== 'gallery' || !is_string($block['layout'] ?? null)
        ) {
            return false;
        }
        $layout = simplexml_load_string($block['layout'], options: LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        return $layout && $layout->getName() === 'layout' && count($layout->children()) === 1
            && count($layout->block->attributes()) === 2 && count($layout->block->children()) === 0
            && (string) $layout->block['name'] === 'gallery' && (string) $layout->block['class'] === AssignProducts::class;
    }

    public function canRender(): bool
    {
        $grid = $this->grid();
        if (!$grid) {
            return false;
        }
        $grid->setTemplate('')->toHtml();
        return $this->supportsColumns($grid);
    }

    public function restore(Category $category, mixed $value): ?array
    {
        if (($category->getStoreId() && !$category->getId()) || $category->getProductsReadonly()
            || ($positions = $this->decodePositions($value)) === null
        ) {
            return null;
        }

        $original = array_map('strval', $category->getProductsPosition());
        if (count($original) > self::MAX_ASSIGNMENTS
            || !$this->canReadProducts(array_keys($original + $positions), (int) $category->getStoreId())
        ) {
            return null;
        }

        return $original == $positions ? [] : ['value' => (object) $positions, 'original' => (object) $original];
    }

    public function validateScopedSave(Category $category, mixed $value): bool
    {
        $store = (int) $category->getStoreId();
        if (!$store || !$category->getId() || $category->isReadonly() || $category->getProductsReadonly()
            || ($positions = $this->decodePositions($value)) === null
            || !$this->canReadProducts(array_keys($positions), $store)
        ) {
            return false;
        }

        // Magento diffs against this website's assignments, leaving other websites alone.
        $category->setProductsPosition($category->getResource()->getProductsPosition($category));
        $category->setPostedProducts($positions);
        return true;
    }

    private function decodePositions(mixed $value): ?array
    {
        if (!is_string($value) || strlen($value) > self::MAX_ASSIGNMENTS * 27 + 2) {
            return null;
        }

        $decoded = json_decode($value, depth: 2);
        if (!$decoded instanceof \stdClass || count((array) $decoded) > self::MAX_ASSIGNMENTS) {
            return null;
        }
        $positions = [];
        foreach ((array) $decoded as $id => $position) {
            if (!is_int($id) || $id < 1 || $id > 4294967295
                || (!is_string($position) && !is_int($position))
                || !preg_match('/\A-?(?:0|[1-9][0-9]{0,9})\z/', (string) $position)
                || (int) $position < -2147483648 || (int) $position > 2147483647
            ) {
                return null;
            }
            $positions[$id] = (string) (int) $position;
        }
        return $positions;
    }

    public function read(Category $category, Http $request, array $input): ?array
    {
        $positions = $category->getProductsPosition();
        $grid = $this->grid();
        if (!$grid || count($positions) > self::MAX_ASSIGNMENTS) {
            return null;
        }
        $ids = $input['selected'] ?? array_keys($positions);
        if (!$this->canReadProducts(array_unique([...array_keys($positions), ...$ids]), (int) $category->getStoreId())) {
            return null;
        }
        $filters = ['in_category' => $input['membership']];
        if ($input['query'] !== '') {
            $filters[$input['field']] = $input['query'];
        }
        $request->setPostValue('selected_products', $ids);
        $request->setParams([
            $grid->getVarNameFilter() => $filters,
            $grid->getVarNameSort() => $input['sort'],
            $grid->getVarNameDir() => $input['direction'],
            $grid->getVarNamePage() => $input['page'],
            $grid->getVarNameLimit() => self::PAGE_SIZE,
        ]);
        $grid->setTemplate('')->toHtml();
        if (!$this->supportsColumns($grid)) {
            return null;
        }
        $collection = $grid->getCollection();
        $total = (int) $collection->getSize();
        $pages = max(1, (int) ceil($total / self::PAGE_SIZE));
        $page = min($pages, $input['page']);
        $collection->setCurPage($page);
        $status = $grid->getColumn('status')->getOptions();
        $visibility = $grid->getColumn('visibility')->getOptions();
        $price = $grid->getColumn('price')->getRenderer();
        $items = [];
        foreach ($collection as $product) {
            $items[] = [
                'id' => (int) $product->getId(),
                'name' => (string) $product->getName(),
                'sku' => (string) $product->getSku(),
                'status' => (string) ($status[$product->getStatus()] ?? ''),
                'enabled' => (int) $product->getStatus() === 1,
                'visibility' => (string) ($visibility[$product->getVisibility()] ?? ''),
                'price' => (string) $price->render($product),
            ];
        }
        return [
            'items' => $items,
            'page' => $page,
            'pages' => $pages,
            'total' => $total,
            'limit' => self::MAX_ASSIGNMENTS,
            'positions' => $input['selected'] === null ? (object) $positions : null,
        ];
    }

    public function input(Http $request): ?array
    {
        $query = $request->getPostValue('query', '');
        $field = $request->getPostValue('field', 'name');
        $membership = $request->getPostValue('membership', '1');
        $sort = $request->getPostValue('sort', 'position');
        $direction = $request->getPostValue('direction', 'asc');
        $page = $request->getPostValue('page', '1');
        $raw = $request->getPostValue('selection');
        if (!is_string($query) || mb_strlen($query) > 120 || !in_array($field, ['name', 'sku'], true)
            || !in_array($membership, ['', '0', '1'], true) || !in_array($sort, ['position', 'name', 'sku', 'entity_id'], true)
            || !in_array($direction, ['asc', 'desc'], true) || !is_string($page) || !ctype_digit($page)
            || strlen($page) > 6 || ($raw !== null && (!is_string($raw) || strlen($raw) > 110002))
        ) {
            return null;
        }
        $selected = $raw !== null ? json_decode($raw, true, 2) : null;
        if ($raw !== null && (!is_array($selected) || !str_starts_with($raw, '[')
            || count($selected) > self::MAX_ASSIGNMENTS || array_filter($selected, static fn ($id): bool =>
                !is_int($id) || $id < 1 || $id > 4294967295))) {
            return null;
        }
        return [
            'query' => trim($query), 'field' => $field, 'membership' => $membership, 'sort' => $sort,
            'direction' => $direction, 'page' => max(1, (int) $page), 'selected' => $selected,
        ];
    }

    private function canReadProducts(array $ids, int $store): bool
    {
        if (!$ids) {
            return true;
        }
        $products = $this->collections->create();
        if ($store) {
            $products->addStoreFilter($store);
        }
        $products->addIdFilter($ids);
        return count($products->getAllIds()) === count($ids);
    }

    private function grid(): ?Product
    {
        $block = $this->layouts->create()->createBlock(AssignProducts::class);
        if (!$block instanceof AssignProducts || !$this->isStockBlock($block, AssignProducts::class)
            || !in_array($block->getTemplate(), [...self::TEMPLATES, ...$this->additionalTemplates], true)
        ) {
            return null;
        }
        $grid = $block->getBlockGrid();
        return $grid instanceof Product && $this->isStockBlock($grid, Product::class)
            && $grid->getTemplate() === 'Magento_Backend::widget/grid/extended.phtml' ? $grid : null;
    }

    private function supportsColumns(Product $grid): bool
    {
        $columns = $grid->getColumns();
        if (array_keys($columns) !== array_keys(self::COLUMNS) || $grid->hasColumnFilters() || $grid->hasColumnRenderers()) {
            return false;
        }
        foreach ($columns as $key => $column) {
            if ([$column->getType() ?: 'text', $column->getIndex()] !== self::COLUMNS[$key]
                || $column->getFilterConditionCallback() || $column->getData('renderer') || $column->getData('filter')
            ) {
                return false;
            }
        }
        return (bool) $columns['position']->getEditable();
    }

    private function isStockBlock(object $block, string $class): bool
    {
        return in_array($block::class, [$class, $class . '\\Interceptor'], true);
    }
}
