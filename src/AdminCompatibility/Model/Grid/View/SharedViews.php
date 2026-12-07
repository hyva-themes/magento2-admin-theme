<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\View;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * Grid views shared with the team (hyva_admin_grid_view). A row with a code redefines the listing's pre-made view
 * of that code for everyone; a row without one is a view an administrator shared.
 */
class SharedViews
{
    public const TABLE = 'hyva_admin_grid_view';
    public const MAX_PER_LISTING = 50;

    private array $rows = [];

    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly Snapshot $snapshots,
        private readonly Json $json
    ) {
    }

    /**
     * @return array<int, array{id: int, code: ?string, label: string, snapshot: array, sortOrder: int, createdBy: ?int}>
     */
    public function forListing(string $namespace): array
    {
        if (isset($this->rows[$namespace])) {
            return $this->rows[$namespace];
        }
        $db = $this->resource->getConnection();
        $rows = $db->fetchAll($db->select()
            ->from($this->resource->getTableName(self::TABLE))
            ->where('namespace = ?', $namespace)
            ->order(['sort_order ASC', 'view_id ASC']));
        $views = [];
        foreach ($rows as $row) {
            try {
                $snapshot = $this->snapshots->normalise($this->json->unserialize((string) $row['snapshot']));
            } catch (\InvalidArgumentException) {
                $snapshot = null;
            }
            if ($snapshot === null) {
                continue;
            }
            $id = (int) $row['view_id'];
            $views[$id] = [
                'id' => $id,
                'code' => $row['code'] !== null && $row['code'] !== '' ? (string) $row['code'] : null,
                'label' => (string) $row['label'],
                'snapshot' => $snapshot,
                'sortOrder' => (int) $row['sort_order'],
                'createdBy' => $row['created_by'] !== null ? (int) $row['created_by'] : null,
            ];
        }

        return $this->rows[$namespace] = $views;
    }

    public function get(string $namespace, int $id): ?array
    {
        return $this->forListing($namespace)[$id] ?? null;
    }

    /** The team's redefinition of a pre-made view, if there is one. */
    public function override(string $namespace, string $code): ?array
    {
        foreach ($this->forListing($namespace) as $view) {
            if ($view['code'] === $code) {
                return $view;
            }
        }
        return null;
    }

    public function create(string $namespace, ?string $code, string $label, array $snapshot, ?int $userId): int
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $order = (int) $db->fetchOne($db->select()->from($table, ['MAX(sort_order)'])->where('namespace = ?', $namespace));
        $db->insert($table, [
            'namespace' => $namespace,
            'code' => $code,
            'label' => $label,
            'snapshot' => $this->json->serialize($snapshot),
            'sort_order' => $order + 1,
            'created_by' => $userId,
        ]);
        unset($this->rows[$namespace]);

        return (int) $db->lastInsertId($table);
    }

    public function update(string $namespace, int $id, string $label, array $snapshot): void
    {
        $db = $this->resource->getConnection();
        $db->update($this->resource->getTableName(self::TABLE), [
            'label' => $label,
            'snapshot' => $this->json->serialize($snapshot),
        ], ['view_id = ?' => $id, 'namespace = ?' => $namespace]);
        unset($this->rows[$namespace]);
    }

    public function delete(string $namespace, int $id): void
    {
        $this->resource->getConnection()->delete(
            $this->resource->getTableName(self::TABLE),
            ['view_id = ?' => $id, 'namespace = ?' => $namespace]
        );
        unset($this->rows[$namespace]);
    }

    /**
     * Puts the listing's shared views in the given order; views left out keep their place after them.
     *
     * @param int[] $ids
     */
    public function reorder(string $namespace, array $ids): void
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName(self::TABLE);
        $known = array_keys($this->forListing($namespace));
        $order = [...array_values(array_intersect(array_map('intval', $ids), $known)), ...$known];
        foreach (array_values(array_unique($order)) as $position => $id) {
            $db->update($table, ['sort_order' => $position + 1], ['view_id = ?' => $id, 'namespace = ?' => $namespace]);
        }
        unset($this->rows[$namespace]);
    }
}
