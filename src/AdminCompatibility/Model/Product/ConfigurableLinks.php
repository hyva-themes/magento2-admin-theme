<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;

class ConfigurableLinks
{
    public const PROOF = 'hyva_admin_configurable_links';

    public function __construct(private readonly ScopedSaveToken $tokens)
    {
    }

    public function issue(Product $product, array $ids): ?string
    {
        return $this->supports($product) ? $this->tokens->issue($product, $this->purpose($ids)) : null;
    }

    public function matches(Product $product, array $post): bool
    {
        $proof = $post[self::PROOF] ?? null;
        $selected = $post[Configurations::ASSOCIATED] ?? null;
        $selected = is_string($selected) ? json_decode($selected, true, 2) : null;
        if (!$this->supports($product) || !is_string($proof) || !is_array($selected) || !array_is_list($selected)) {
            return false;
        }
        $seen = [(int) $product->getId() => true];
        foreach ($selected as $id) {
            if ((!is_int($id) && !(is_string($id) && (string) (int) $id === $id))
                || (int) $id <= 0 || isset($seen[(int) $id])
            ) {
                return false;
            }
            $seen[(int) $id] = true;
        }
        $type = $product->getTypeInstance();
        if (!$type instanceof Configurable) {
            return false;
        }
        $ids = array_merge(...array_values($type->getChildrenIds((int) $product->getId(), false)));
        return $this->tokens->matches($product, $this->purpose($ids), $proof);
    }

    private function supports(Product $product): bool
    {
        return $product->getId() && $product->getTypeId() === Configurable::TYPE_CODE
            && !(int) $product->getStoreId() && !$product->isReadonly();
    }

    private function purpose(array $ids): string
    {
        $ids = array_map('intval', $ids);
        sort($ids, SORT_NUMERIC);
        return self::PROOF . ':' . hash('sha256', json_encode($ids, JSON_THROW_ON_ERROR));
    }
}
