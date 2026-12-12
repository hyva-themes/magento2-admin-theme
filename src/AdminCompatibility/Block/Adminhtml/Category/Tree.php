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

    /**
     * Whether this request renders one lazily loaded branch rather than the initial tree.
     *
     * @var bool
     */
    private bool $loadingBranch = false;

    /**
     * The new category's parent once looked up: false when there is none, null before the lookup.
     *
     * @var Category|false|null
     */
    private Category|false|null $pendingParent = null;

    /**
     * Leave product counts out of Magento's tree query; the rows add their own counts in one grouped query.
     *
     * @return void
     */
    protected function _construct(): void
    {
        parent::_construct();
        $this->_withProductCount = false;
    }

    /**
     * Title the add page "Untitled category" while it creates a category under a parent.
     *
     * The shell's page heading on the add page says what the page header does ("Untitled category", D-050) rather
     * than Magento's "New Category". The browser tab keeps Magento's title.
     *
     * @return $this
     */
    protected function _prepareLayout()
    {
        $title = $this->getLayout()->getBlock('page.title');
        if ($title && $this->getPendingParent() !== null) {
            $title->setPageTitle(__('Untitled category'));
        }

        return parent::_prepareLayout();
    }

    /**
     * Name a tree row with the category name alone, without Magento's product count.
     *
     * @param \Magento\Framework\Data\Tree\Node $node
     * @return string
     */
    public function buildNodeName($node): string
    {
        return (string) $node->getName();
    }

    /**
     * Find the parent a new category is being added to, or null when not adding one.
     *
     * The parent a category that is not created yet goes into (catalog/category/add/parent/<id>): the tree opens to
     * it and shows the new category as its last row (tree-node.phtml). Null on any other page.
     *
     * @return Category|null
     */
    public function getPendingParent(): ?Category
    {
        if ($this->pendingParent === null) {
            $this->pendingParent = false;
            $category = $this->getCategory();
            $parentId = (int) $this->getRequest()->getParam('parent');
            if ($category instanceof Category && !$category->getId() && $parentId > Category::TREE_ROOT_ID
                && !$this->isFullTreeRequest() && !$this->loadingBranch
            ) {
                $parent = $this->_categoryFactory->create()->load($parentId);
                $this->pendingParent = $parent->getId() ? $parent : false;
            }
        }

        return $this->pendingParent ?: null;
    }

    /**
     * Magento's, with the new category's parent loaded too (it may sit deeper than the first levels).
     *
     * @param \Magento\Framework\Data\Tree\Node|null $parentNodeCategory
     * @param int $recursionLevel
     * @return \Magento\Framework\Data\Tree\Node|null
     */
    public function getRoot($parentNodeCategory = null, $recursionLevel = 3)
    {
        $pending = $this->getPendingParent();
        if ($pending === null || ($parentNodeCategory !== null && $parentNodeCategory->getId())
            || $this->_coreRegistry->registry('root') !== null
        ) {
            return parent::getRoot($parentNodeCategory, $recursionLevel);
        }
        $storeId = (int) $this->getRequest()->getParam('store');
        $rootId = $storeId
            ? (int) $this->_storeManager->getStore($storeId)->getRootCategoryId()
            : Category::TREE_ROOT_ID;
        $tree = $this->_categoryTree->load(null, $recursionLevel);
        $tree->loadEnsuredNodes($pending, $tree->getNodeById($rootId));
        $tree->addCollectionData($this->getCategoryCollection());
        $root = $tree->getNodeById($rootId);
        if ($root) {
            $root->setIsVisible(true);
            if ((int) $root->getId() === Category::TREE_ROOT_ID) {
                $root->setName(__('Root'));
            }
        }
        $this->_coreRegistry->register('root', $root);

        return $root;
    }

    /**
     * Magento's, and on the add page the new category's parent and the categories above it open.
     *
     * @param \Magento\Framework\Data\Tree\Node|array $node
     * @return bool
     */
    protected function _isParentSelectedCategory($node)
    {
        $pending = $this->getPendingParent();
        if ($pending !== null && $node && in_array($node->getId(), $pending->getPathIds())) {
            return true;
        }

        return parent::_isParentSelectedCategory($node);
    }

    /**
     * Build the tree rows for the navigation: the store's catalogue, or every root category for all stores.
     *
     * @return array
     */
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

    /**
     * Build the child rows of the requested category, for a branch the tree loads when opened.
     *
     * @return array
     */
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
     * Add each row's product count, level, and for a root the stores that use it.
     *
     * Adds what each row shows beside its name: the own product count ('count', one grouped query for the whole
     * response), the level, and for a root (a catalogue) the stores that use it ('usedBy').
     *
     * @param array $nodes
     * @return array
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
     * List the row action URLs with a placeholder id, keyed by action.
     *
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
            'storefront' => $this->getUrl(
                'hyva_admin_config/category/storefront',
                ['id' => self::ID_PLACEHOLDER, 'store' => $store]
            ),
        ];
        if ($store === 0 && $this->canAddSubCategory()) {
            $urls['add'] = $this->getUrl('catalog/category/add', ['parent' => self::ID_PLACEHOLDER, 'store' => 0]);
        }
        if ($this->_authorization->isAllowed('Magento_Catalog::categories')) {
            $urls['delete'] = $this->getUrl(
                'catalog/category/delete',
                ['id' => self::ID_PLACEHOLDER, 'store' => $store]
            );
        }

        return $urls;
    }

    /**
     * Get the URL that searches categories in the current store.
     *
     * @return string
     */
    public function getSearchUrl(): string
    {
        return $this->getUrl('hyva_admin_config/category/selector', ['_query' => [
            'mode' => 'search', 'store' => (int) $this->getStore()->getId(),
        ]]);
    }

    /**
     * Check whether this is a branch request for the whole tree, as the tree's search asks for.
     *
     * @return bool
     */
    public function isFullTreeRequest(): bool
    {
        return $this->getRequest()->getFullActionName() === 'hyva_admin_config_category_branch'
            && $this->getRequest()->getParam('tree_all') === '1';
    }

    /**
     * Get the URL that loads the whole tree of the current store at once.
     *
     * @return string
     */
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

    /**
     * Magento's row data, with a URL to load the children of a row whose branch is not loaded yet.
     *
     * @param \Magento\Framework\Data\Tree\Node|array $node
     * @param int $level
     * @return array
     */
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

    /**
     * Check whether rows can be dragged: an existing, editable category is open and the request allows moving.
     *
     * @return bool
     */
    public function canMoveNodes(): bool
    {
        $category = $this->getCategory();
        return $category instanceof Category && (int) $category->getId() > 0 && !$category->isReadonly()
            && (!($this->loadingBranch || $this->isFullTreeRequest())
                || $this->getRequest()->getParam('tree_move') === '1');
    }

    /**
     * Check whether Magento lets this category move to another place in the tree.
     *
     * @param Category $category
     * @return bool
     */
    public function canMoveCategory(Category $category): bool
    {
        $node = $this->getNode($category, 1);
        return $node && $this->_isCategoryMoveable($node);
    }

    /**
     * Get the edit URL of a category in the current store.
     *
     * @param int $id
     * @return string
     */
    public function getNodeUrl(int $id): string
    {
        return $this->getUrl('catalog/category/edit', [
            'id' => $id,
            'store' => (int) $this->getStore()->getId(),
        ]);
    }

    /**
     * Get the URL that adds a root category, or a subcategory of the open category.
     *
     * @param bool $root
     * @return string
     */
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
