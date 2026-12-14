<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Controller\Adminhtml\Category;

use Hyva\AdminCompatibility\Model\Category\SelectorTree;
use Hyva\AdminCompatibility\Model\Category\TreeFacts;
use Magento\Backend\App\Action;
use Magento\Catalog\Model\Category;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;

/**
 * The shared category selector's data: a branch (mode=children&parent=), a search (mode=search&q=), saved selections
 * (mode=lookup&ids=1,2) and everything inside a branch (mode=branch&parent=). Names come from the given store view.
 * The Categories tree's own search adds tree=1: its hits then come in the tree's order, each with its product count,
 * and with the number of categories in the tree ("6 of 62 categories").
 *
 * Category names are read wherever categories are chosen, so any of the resources in $resources (set in di.xml: the
 * category, product, rule, widget and URL rewrite pages) may read them; a page with its own resource adds it there.
 */
class Selector extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Catalog::categories';

    /**
     * @param array<string, string> $resources
     */
    public function __construct(
        Action\Context $context,
        private readonly SelectorTree $tree,
        private readonly JsonFactory $json,
        private readonly StoreManagerInterface $stores,
        private readonly TreeFacts $facts,
        private readonly array $resources = []
    ) {
        parent::__construct($context);
    }

    public function execute(): Json
    {
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        $request = $this->getRequest();
        $store = filter_var($request->getParam('store', '0'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        try {
            $store = $store === false ? false : (int) $this->stores->getStore($store)->getId();
        } catch (NoSuchEntityException) {
            $store = false;
        }
        if ($store === false) {
            return $result->setHttpResponseCode(400)->setData(['items' => []]);
        }

        $data = match ($request->getParam('mode')) {
            'children' => ($parent = $this->parent()) === null ? null
                : ['items' => $this->tree->children($parent, $store)],
            'search' => ($term = $this->term()) === null ? null : $this->inTreeOrder($this->tree->search($term, $store)),
            'lookup' => ($ids = $this->ids()) === null ? null : ['items' => $this->tree->lookup($ids, $store)],
            'branch' => ($parent = $this->parent(false)) === null ? null
                : (($items = $this->tree->descendants($parent, $store)) === null
                    ? ['items' => [], 'tooMany' => true, 'limit' => SelectorTree::BRANCH_LIMIT]
                    : ['items' => $items]),
            default => null,
        };

        return $data === null ? $result->setHttpResponseCode(400)->setData(['items' => []]) : $result->setData($data);
    }

    protected function _isAllowed(): bool
    {
        foreach ([self::ADMIN_RESOURCE, ...array_values($this->resources)] as $resource) {
            if (is_string($resource) && $resource !== '' && $this->_authorization->isAllowed($resource)) {
                return true;
            }
        }

        return false;
    }

    /**
     * For the Categories tree (tree=1): hits in the tree's own order, each with its product count, and the tree's size.
     *
     * @param array{items: list<array<string, mixed>>, total: int} $result
     * @return array<string, mixed>
     */
    private function inTreeOrder(array $result): array
    {
        if ($this->getRequest()->getParam('tree') !== '1') {
            return $result;
        }
        $ids = array_map(static fn (array $item): int => (int) $item['id'], $result['items']);
        $counts = $this->facts->counts($ids);
        $positions = $this->facts->positions(array_merge($ids, ...array_map(
            static fn (array $item): array => array_map('intval', $item['parents']),
            $result['items']
        )));
        $key = static fn (array $item): array => array_map(
            static fn ($id): int => $positions[(int) $id] ?? 0,
            [...$item['parents'], $item['id']]
        );
        $items = array_map(static fn (array $item): array => $item + ['count' => $counts[(int) $item['id']] ?? 0], $result['items']);
        usort($items, static function (array $a, array $b) use ($key): int {
            $left = $key($a);
            $right = $key($b);
            foreach ($left as $index => $position) {
                if (!isset($right[$index])) {
                    return 1;
                }
                if ($position !== $right[$index]) {
                    return $position <=> $right[$index];
                }
            }

            return count($left) <=> count($right);
        });

        return ['items' => $items, 'total' => $result['total'], 'all' => $this->facts->total()];
    }

    private function parent(bool $allowTreeRoot = true): ?int
    {
        $parent = filter_var($this->getRequest()->getParam('parent', (string) Category::TREE_ROOT_ID), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => $allowTreeRoot ? Category::TREE_ROOT_ID : Category::TREE_ROOT_ID + 1, 'max_range' => 4294967295],
        ]);

        return $parent === false ? null : $parent;
    }

    private function term(): ?string
    {
        $term = $this->getRequest()->getParam('q', '');
        if (!is_string($term) || mb_strlen($term) > 255 || trim($term) === '') {
            return null;
        }

        return trim($term);
    }

    /** @return list<int>|null */
    private function ids(): ?array
    {
        $ids = $this->getRequest()->getParam('ids', '');
        if (!is_string($ids) || strlen($ids) > 6000 || !preg_match('/\A[0-9]+(?:,[0-9]+)*\z/', $ids)) {
            return null;
        }

        return array_map('intval', explode(',', $ids));
    }
}
