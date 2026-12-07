<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\ResourceModel\Category\Collection;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory;

/**
 * Categories for the shared category selector, a branch or a search at a time so a store with thousands of categories
 * never sends its whole tree. Each node carries the names of its ancestors in the requested store view, so a search
 * hit or a chip can show where it sits ("Default Category / Women / Tops").
 *
 * @phpstan-type Node array{id: string, name: string, path: list<string>, parents: list<string>, active: bool, children: int}
 */
class SelectorTree
{
    public const SEARCH_LIMIT = 50;
    public const LOOKUP_LIMIT = 500;
    public const BRANCH_LIMIT = 1000;

    public function __construct(
        private readonly CollectionFactory $collections
    ) {
    }

    /**
     * The direct children of a category, in their admin order. The tree root (1) lists the root categories.
     *
     * @return list<Node>
     */
    public function children(int $parent, int $store): array
    {
        $collection = $this->collection($store)->addFieldToFilter('parent_id', $parent)
            ->setOrder('position', Collection::SORT_ORDER_ASC);

        return $this->nodes($collection, $store);
    }

    /**
     * Categories whose name contains the term (or whose ID is the term), best matches first.
     *
     * @return array{items: list<Node>, total: int}
     */
    public function search(string $term, int $store): array
    {
        $collection = $this->collection($store);
        $filters = [['attribute' => 'name', 'like' => '%' . strtr($term, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%']];
        if (preg_match('/\A[1-9][0-9]{0,9}\z/', $term)) {
            $filters[] = ['attribute' => 'entity_id', 'eq' => $term];
        }
        $collection->addAttributeToFilter($filters);
        $total = (int) $collection->getSize();
        $collection->setOrder('level', Collection::SORT_ORDER_ASC)->setOrder('position', Collection::SORT_ORDER_ASC)
            ->setPageSize(self::SEARCH_LIMIT)->setCurPage(1);
        $items = $this->nodes($collection, $store);
        // Names that start with the term first, then shallower categories: "Tops" before "Women / Tank tops".
        $needle = mb_strtolower($term);
        usort($items, static fn (array $a, array $b): int => [
            !str_starts_with(mb_strtolower($a['name']), $needle), count($a['path']), implode('/', $a['path']),
        ] <=> [
            !str_starts_with(mb_strtolower($b['name']), $needle), count($b['path']), implode('/', $b['path']),
        ]);

        return ['items' => $items, 'total' => $total];
    }

    /**
     * The given categories, for chips of a saved selection. Unknown IDs are left out.
     *
     * @param list<int> $ids
     * @return list<Node>
     */
    public function lookup(array $ids, int $store): array
    {
        $ids = array_slice(array_values(array_unique(array_filter($ids, static fn (int $id): bool => $id > Category::TREE_ROOT_ID))), 0, self::LOOKUP_LIMIT);
        if (!$ids) {
            return [];
        }

        return $this->nodes($this->collection($store)->addIdFilter($ids), $store);
    }

    /**
     * Every category inside a branch, for "select all inside", or null when the branch is too large to select at once.
     *
     * @return list<Node>|null
     */
    public function descendants(int $parent, int $store): ?array
    {
        $branch = $this->collection($store)->addIdFilter([$parent])->getFirstItem();
        $path = (string) $branch->getData('path');
        if (!$branch->getId() || $path === '') {
            return [];
        }
        $collection = $this->collection($store)->addFieldToFilter('path', ['like' => $path . '/%']);
        if ((int) $collection->getSize() > self::BRANCH_LIMIT) {
            return null;
        }
        $collection->setOrder('path', Collection::SORT_ORDER_ASC);

        return $this->nodes($collection, $store);
    }

    private function collection(int $store): Collection
    {
        $collection = $this->collections->create();
        $collection->setStoreId($store)
            ->addAttributeToSelect(['name', 'is_active'])
            ->addFieldToFilter('path', ['like' => Category::TREE_ROOT_ID . '/%']);

        return $collection;
    }

    /** @return list<Node> */
    private function nodes(Collection $collection, int $store): array
    {
        $categories = [];
        $ancestors = [];
        foreach ($collection as $category) {
            $parents = array_slice(explode('/', (string) $category->getData('path')), 1, -1);
            $categories[] = [$category, $parents];
            array_push($ancestors, ...$parents);
        }
        $names = $this->names(array_unique($ancestors), $store);
        $nodes = [];
        foreach ($categories as [$category, $parents]) {
            $nodes[] = [
                'id' => (string) $category->getId(),
                'name' => (string) $category->getName(),
                'path' => array_map(static fn (string $id): string => $names[$id] ?? '#' . $id, $parents),
                'parents' => $parents,
                'active' => (bool) $category->getData('is_active'),
                'children' => (int) $category->getData('children_count'),
            ];
        }

        return $nodes;
    }

    /**
     * @param list<string> $ids
     * @return array<string, string>
     */
    private function names(array $ids, int $store): array
    {
        if (!$ids) {
            return [];
        }
        $collection = $this->collections->create();
        $collection->setStoreId($store)->addAttributeToSelect('name')->addIdFilter($ids);
        $names = [];
        foreach ($collection as $category) {
            $names[(string) $category->getId()] = (string) $category->getName();
        }

        return $names;
    }
}
