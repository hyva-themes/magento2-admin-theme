<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\MediaGallery;

/**
 * Pages a Media Storage folder for the picker. The server decides whether another page exists, so the picker never
 * has to guess from its own page size.
 */
class FilesystemImagePage
{
    public const DEFAULT_SIZE = 20;
    public const MAX_SIZE = 100;

    /**
     * The requested page size, capped; null when the value is not a positive whole number.
     */
    public function size(mixed $requested): ?int
    {
        if ($requested === null) {
            return self::DEFAULT_SIZE;
        }
        if (!is_string($requested) || !preg_match('/\A[1-9][0-9]{0,5}\z/', $requested)) {
            return null;
        }

        return min((int) $requested, self::MAX_SIZE);
    }

    /**
     * @template T
     * @param T[] $items
     * @return array{items: T[], hasMore: bool}
     */
    public function slice(array $items, int $page, int $size): array
    {
        $offset = (max($page, 1) - 1) * $size;

        return [
            'items' => array_slice(array_values($items), $offset, $size),
            'hasMore' => count($items) > $offset + $size,
        ];
    }
}
