<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Magento\Framework\App\ResourceConnection;

/**
 * Counts the indexed assets beneath each child of a folder with one grouped query, so the folder tiles can show
 * how much they hold without walking the file system.
 */
class FolderCounts
{
    public function __construct(private readonly ResourceConnection $resources)
    {
    }

    /**
     * @param string[] $children Child folder paths, each directly inside $folder.
     * @return array<string, int> Asset count by child path.
     */
    public function count(string $folder, array $children): array
    {
        if (!$children) {
            return [];
        }
        $connection = $this->resources->getConnection();
        $prefix = $folder === '' ? '' : trim($folder, '/') . '/';
        $child = new \Zend_Db_Expr(sprintf(
            "SUBSTRING_INDEX(SUBSTRING(CAST(path AS BINARY), %d), '/', 1)",
            strlen($prefix) + 1
        ));
        $select = $connection->select()
            ->from($this->resources->getTableName('media_gallery_asset'), ['child' => $child, 'total' => 'COUNT(*)'])
            ->where('path LIKE ?', strtr($prefix, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%/%')
            ->group('child');
        if ($prefix !== '') {
            $select->where(sprintf('LEFT(CAST(path AS BINARY), %d) = %s', strlen($prefix), $connection->quote($prefix)));
        }
        $counts = [];
        foreach ($connection->fetchPairs($select) as $name => $total) {
            $counts[$prefix . $name] = (int) $total;
        }

        return array_map(static fn (string $path): int => $counts[$path] ?? 0, array_combine($children, $children));
    }
}
