<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\ResourceModel\Product\Relation;

class ConfigurableConversion
{
    public const PROOF = 'hyva_admin_configurable_conversion';

    public function __construct(private readonly ScopedSaveToken $tokens, private readonly Relation $relations)
    {
    }

    public function prepare(Product $product): ?string
    {
        return $this->isEligible($product) ? $this->tokens->issue($product, $this->purpose($product)) : null;
    }

    public function matches(Product $product, string $proof, array $post): bool
    {
        $set = (string) $product->getAttributeSetId();
        if (!$this->isEligible($product) || !$this->tokens->matches($product, $this->purpose($product), $proof)
            || ($post['product']['attribute_set_id'] ?? null) !== $set
            || ($post['new-variations-attribute-set-id'] ?? null) !== $set
            || ($post['associated_product_ids_serialized'] ?? null) !== '[]'
            || !empty($post['configurations']) || !empty($post['product']['options'])
        ) {
            return false;
        }
        $attributes = $post['attributes'] ?? null;
        $matrix = $post[Configurations::MATRIX] ?? null;
        $matrix = is_string($matrix) ? json_decode($matrix, true) : null;
        if (!is_array($attributes) || !$attributes || !is_array($matrix) || !array_is_list($matrix) || !$matrix) {
            return false;
        }
        foreach ($attributes as $id) {
            if (!is_string($id) || !ctype_digit($id)) {
                return false;
            }
            $attribute = $product->getResource()->getAttribute($id);
            if (!$attribute || !$attribute->isInSet($product->getAttributeSetId())) {
                return false;
            }
        }
        $media = array_fill_keys(['media_gallery', ...VariationMediaStage::ROLES], true);
        $hasMediaProof = is_string($post[VariationMediaStage::FIELD] ?? null);
        foreach ($matrix as $row) {
            if (!is_array($row) || ($row['newProduct'] ?? null) !== 1 || isset($row['id'])
                || (!$hasMediaProof && array_intersect_key($row, $media))
            ) {
                return false;
            }
        }
        return true;
    }

    private function isEligible(Product $product): bool
    {
        return $product->getId() && in_array($product->getTypeId(), [Type::TYPE_SIMPLE, Type::TYPE_VIRTUAL], true)
            && !(int) $product->getStoreId()
            && !$product->isReadonly() && !$product->getOptions() && !$product->getHasOptions()
            && !$this->relations->getRelationsByChildren([(int) $product->getId()]);
    }

    private function purpose(Product $product): string
    {
        return self::PROOF . ':' . hash('sha256', $product->getSku() . ':' . $product->getUpdatedAt());
    }
}
