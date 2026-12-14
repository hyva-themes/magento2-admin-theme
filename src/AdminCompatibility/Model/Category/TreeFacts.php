<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Category;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * What the category tree shows beside each name: a category's own product count, and which stores use a root
 * category (a catalogue); and for its search, the tree's size and each category's place among its siblings.
 *
 * Counts come from one grouped query over the categories a response renders (the initial tree or one branch), so a
 * large catalogue costs one indexed query per loaded branch, never one per category. They are the category's own
 * assignments, as in Magento's tree; products shown through an anchor's subcategories are not added.
 */
class TreeFacts implements ArgumentInterface
{
    /** @var array<int, list<string>>|null */
    private ?array $catalogues = null;

    public function __construct(
        private readonly ResourceConnection $resources,
        private readonly StoreManagerInterface $stores
    ) {
    }

    /**
     * @param list<int> $ids
     * @return array<int, int> category id => products assigned to it
     */
    public function counts(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 1)));
        if (!$ids) {
            return [];
        }
        $connection = $this->resources->getConnection();
        $counts = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $select = $connection->select()
                ->from($this->resources->getTableName('catalog_category_product'), ['category_id', 'total' => 'COUNT(*)'])
                ->where('category_id IN (?)', $chunk)
                ->group('category_id');
            foreach ($connection->fetchPairs($select) as $id => $total) {
                $counts[(int) $id] = (int) $total;
            }
        }

        return $counts;
    }

    /**
     * How many categories the tree holds (catalogues included, the hidden tree root not), for "6 of 62 categories".
     */
    public function total(): int
    {
        $connection = $this->resources->getConnection();

        return (int) $connection->fetchOne($connection->select()
            ->from($this->resources->getTableName('catalog_category_entity'), ['COUNT(*)'])
            ->where('level > 0'));
    }

    /**
     * Each category's position among its siblings, so search hits can be listed in the tree's own order.
     *
     * @param list<int> $ids
     * @return array<int, int> category id => position
     */
    public function positions(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 1)));
        $connection = $this->resources->getConnection();
        $positions = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $select = $connection->select()
                ->from($this->resources->getTableName('catalog_category_entity'), ['entity_id', 'position'])
                ->where('entity_id IN (?)', $chunk);
            foreach ($connection->fetchPairs($select) as $id => $position) {
                $positions[(int) $id] = (int) $position;
            }
        }

        return $positions;
    }

    /**
     * The stores (Magento's store groups) that use a root category for their menu.
     *
     * @return list<string>
     */
    public function storesUsing(int $rootId): array
    {
        if ($this->catalogues === null) {
            $this->catalogues = [];
            foreach ($this->stores->getGroups() as $group) {
                $this->catalogues[(int) $group->getRootCategoryId()][] = (string) $group->getName();
            }
        }

        return $this->catalogues[$rootId] ?? [];
    }
}
