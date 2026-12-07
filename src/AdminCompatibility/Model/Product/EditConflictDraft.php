<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Framework\App\Request\DataPersistorInterface;

class EditConflictDraft
{
    public const PARAM = 'hyva_product_conflict';
    private const KEY = 'hyva_admin_product_conflict_drafts';

    public function __construct(private readonly DataPersistorInterface $data)
    {
    }

    public function keep(int $id, int $store, array $post, string $revision): string
    {
        $entries = (array) $this->data->get(self::KEY);
        $key = bin2hex(random_bytes(16));
        $entries[$key] = ['id' => $id, 'store' => $store, 'post' => $post, 'revision' => $revision];
        $this->data->set(self::KEY, array_slice($entries, -8, null, true));
        return $key;
    }

    public function take(mixed $key, int $id, int $store): ?array
    {
        if (!is_string($key) || !preg_match('/\A[a-f0-9]{32}\z/', $key)) {
            return null;
        }
        $entries = (array) $this->data->get(self::KEY);
        $entry = $entries[$key] ?? null;
        if ($entry === null || $entry['id'] !== $id || $entry['store'] !== $store) {
            return null;
        }
        unset($entries[$key]);
        $this->data->set(self::KEY, $entries);
        return $entry;
    }
}
