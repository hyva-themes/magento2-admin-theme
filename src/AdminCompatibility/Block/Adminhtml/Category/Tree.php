<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Block\Adminhtml\Category;

use Hyva\AdminCompatibility\Model\Category\TreeFacts;
use Magento\Catalog\Block\Adminhtml\Category\Tree as CategoryTree;
use Magento\Catalog\Model\Category;

class Tree extends CategoryTree
{
    public const ID_PLACEHOLDER = '00000';
    private const INITIAL_DEPTH = 3;
    private bool $loadingBranch = false;

    protected function _construct(): void
    {
        parent::_construct();
        $this->_withProductCount = false;
    }

    public function buildNodeName($node): string
    {
        return (string) $node->getName();
    }

    public function getNavigation(): array
    {
        $root = $this->getRoot(null, $this->isFullTreeRequest() ? 0 : self::INITIAL_DEPTH);
        if (!$root) {
            return [];
        }

        $node = $this->_getNodeJson($root);
        if ((int) $root->getId() === Category::TREE_ROOT_ID) {
            return $this->withFacts($node['children'] ?? []);
        }

        $node['allowDrag'] = false;
        $node['expanded'] = true;
        return $this->withFacts([$node]);
    }

    public function getNavigationBranch(): array
    {
        $this->loadingBranch = true;
        $category = $this->getCategory();
        if (!$category instanceof Category) {
            return [];
        }

        return $this->withFacts($this->_getNodeJson($this->getNode($category, 1))['children'] ?? []);
    }

    /**
     * Adds what each row shows beside its name: the own product count ('count', one grouped query for the whole
     * response), the level, and for a root (a catalogue) the stores that use it ('usedBy').
     */
    private function withFacts(array $nodes): array
    {
        $facts = $this->getData('facts');
        if (!$facts instanceof TreeFacts) {
            return $nodes;
        }
        $ids = [];
        $collect = static function (array $list) use (&$collect, &$ids): void {
            foreach ($list as $node) {
                $ids[] = (int) $node['id'];
                $collect($node['children'] ?? []);
            }
        };
        $collect($nodes);
        $counts = $facts->counts($ids);
        $decorate = static function (array $list) use (&$decorate, $counts, $facts): array {
            foreach ($list as $index => $node) {
                $level = substr_count((string) $node['path'], '/');
                $node['level'] = $level;
                $node['count'] = $counts[(int) $node['id']] ?? 0;
                if ($level === 1) {
                    $node['usedBy'] = $facts->storesUsing((int) $node['id']);
                }
                if (!empty($node['children'])) {
                    $node['children'] = $decorate($node['children']);
                }
                $list[$index] = $node;
            }

            return $list;
        };

        return $decorate($nodes);
    }

    /**
     * Admin URLs with a placeholder id, for the row menu and the search results: one URL per action instead of one
     * per row. The key is per route, so the placeholder can be swapped in the browser.
     *
     * @return array<string, string>
     */
    public function getRowUrls(): array
    {
        $store = (int) $this->getStore()->getId();
        $urls = [
            'edit' => $this->getUrl('catalog/category/edit', ['id' => self::ID_PLACEHOLDER, 'store' => $store]),
            'storefront' => $this->getUrl('hyva_admin_config/category/storefront', ['id' => self::ID_PLACEHOLDER, 'store' => $store]),
        ];
        if ($store === 0 && $this->canAddSubCategory()) {
            $urls['add'] = $this->getUrl('catalog/category/add', ['parent' => self::ID_PLACEHOLDER, 'store' => 0]);
        }
        if ($this->_authorization->isAllowed('Magento_Catalog::categories')) {
            $urls['delete'] = $this->getUrl('catalog/category/delete', ['id' => self::ID_PLACEHOLDER, 'store' => $store]);
        }

        return $urls;
    }

    public function getSearchUrl(): string
    {
        return $this->getUrl('hyva_admin_config/category/selector', ['_query' => [
            'mode' => 'search', 'store' => (int) $this->getStore()->getId(),
        ]]);
    }

    public function isFullTreeRequest(): bool
    {
        return $this->getRequest()->getFullActionName() === 'hyva_admin_config_category_branch'
            && $this->getRequest()->getParam('tree_all') === '1';
    }

    public function getFullTreeUrl(): string
    {
        $store = $this->getStore();
        return $this->getUrl('hyva_admin_config/category/branch', [
            'id' => $this->getCategoryId() ?: ($store->getRootCategoryId() ?: Category::TREE_ROOT_ID),
            'store' => (int) $store->getId(),
            'tree_move' => (int) $this->canMoveNodes(),
            'tree_all' => 1,
        ]);
    }

    protected function _getNodeJson($node, $level = 0): array
    {
        $item = parent::_getNodeJson($node, $level);
        if (isset($item['children']) && !$item['children'] && !$this->isFullTreeRequest()
            && ($this->loadingBranch || substr_count((string) $item['path'], '/') > self::INITIAL_DEPTH)
        ) {
            $item['childrenUrl'] = $this->getUrl('hyva_admin_config/category/branch', [
                'id' => $item['id'],
                'store' => $item['store'],
                'tree_move' => (int) $this->canMoveNodes(),
            ]);
        }

        return $item;
    }

    public function canMoveNodes(): bool
    {
        $category = $this->getCategory();
        return $category instanceof Category && (int) $category->getId() > 0 && !$category->isReadonly()
            && (!($this->loadingBranch || $this->isFullTreeRequest())
                || $this->getRequest()->getParam('tree_move') === '1');
    }

    public function canMoveCategory(Category $category): bool
    {
        $node = $this->getNode($category, 1);
        return $node && $this->_isCategoryMoveable($node);
    }

    public function getNodeUrl(int $id): string
    {
        return $this->getUrl('catalog/category/edit', [
            'id' => $id,
            'store' => (int) $this->getStore()->getId(),
        ]);
    }

    public function getAddUrl(bool $root): string
    {
        return $this->getUrl('catalog/category/add', [
            'parent' => $root ? Category::TREE_ROOT_ID : (int) $this->getCategoryId(),
            'store' => 0,
        ]);
    }

    /**
     * The open category's parent, for "Next to …" in the Add menu; null for a root (a catalogue) or a new category.
     *
     * @return array{name: string, url: string}|null
     */
    public function getSiblingAdd(): ?array
    {
        $category = $this->getCategory();
        if (!$category instanceof Category || !$category->getId()) {
            return null;
        }
        $parentId = (int) $category->getParentId();
        if ($parentId <= Category::TREE_ROOT_ID) {
            return null;
        }
        $parent = $category->getParentCategory();

        return [
            'name' => (string) $parent->getName(),
            'url' => $this->getUrl('catalog/category/add', ['parent' => $parentId, 'store' => 0]),
        ];
    }
}
