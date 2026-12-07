<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Model\MediaGallery;

use Magento\Framework\Api\Filter;
use Magento\Framework\Api\SearchCriteria\CollectionProcessor\FilterProcessor\CustomFilterInterface;
use Magento\Framework\Data\Collection\AbstractDb;

/**
 * Matches every asset inside a folder and its sub-folders, so paging, sorting and search stay in SQL.
 * The prefix comparison is binary, like Magento's own folder filter, so "Banners" and "banners" stay apart.
 */
class FolderTreeFilter implements CustomFilterInterface
{
    public const FIELD = 'hyva_folder_tree';

    public function apply(Filter $filter, AbstractDb $collection): bool
    {
        $prefix = trim((string) $filter->getValue(), '/') . '/';
        $connection = $collection->getConnection();
        $collection->getSelect()
            ->where('path LIKE ?', strtr($prefix, ['\\' => '\\\\', '%' => '\%', '_' => '\_']) . '%')
            ->where(sprintf('LEFT(CAST(path AS BINARY), %d) = %s', strlen($prefix), $connection->quote($prefix)));

        return true;
    }
}
