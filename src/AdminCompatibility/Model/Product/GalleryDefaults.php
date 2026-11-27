<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Gallery\DefaultValueProcessor;
use Magento\Framework\ObjectManagerInterface;

final class GalleryDefaults
{
    public function __construct(private readonly ObjectManagerInterface $objects)
    {
    }

    public function supportsScopedEditing(): bool
    {
        return class_exists(DefaultValueProcessor::class);
    }

    public function process(Product $product, ?array $data = null): ?array
    {
        if ($this->supportsScopedEditing()) {
            return $this->objects->get(DefaultValueProcessor::class)->process($product, $data);
        }
        return $data ?? $product->getData('media_gallery');
    }
}
