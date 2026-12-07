<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

use Magento\Framework\DataObject;

/**
 * Orders Media Storage files for the picker. Magento lists a folder oldest first; the picker offers the same choices
 * as the Enhanced Media Gallery listing so switching storage keeps the toolbar the same.
 */
class FilesystemImageOrder
{
    public const NEWEST = 'newest';
    public const OLDEST = 'oldest';
    public const NAME = 'name';
    public const NAME_DESC = 'name_desc';
    public const LARGEST = 'largest';
    public const ORDERS = [self::NEWEST, self::OLDEST, self::NAME, self::NAME_DESC, self::LARGEST];

    public function isOrder(mixed $order): bool
    {
        return in_array($order, self::ORDERS, true);
    }

    /**
     * @param DataObject[] $files
     * @return DataObject[]
     */
    public function sort(array $files, string $order): array
    {
        $files = array_values($files);
        $byName = static fn (DataObject $a, DataObject $b): int
            => strnatcasecmp((string) $a->getName(), (string) $b->getName()) ?: strcmp((string) $a->getName(), (string) $b->getName());
        $byTime = static fn (DataObject $a, DataObject $b): int
            => ((int) $a->getMtime() <=> (int) $b->getMtime()) ?: $byName($a, $b);
        usort($files, match ($order) {
            self::NEWEST => static fn (DataObject $a, DataObject $b): int
                => ((int) $b->getMtime() <=> (int) $a->getMtime()) ?: $byName($a, $b),
            self::NAME => $byName,
            self::NAME_DESC => static fn (DataObject $a, DataObject $b): int => $byName($b, $a),
            self::LARGEST => static fn (DataObject $a, DataObject $b): int
                => ((int) $b->getSize() <=> (int) $a->getSize()) ?: $byName($a, $b),
            default => $byTime,
        });

        return $files;
    }
}
