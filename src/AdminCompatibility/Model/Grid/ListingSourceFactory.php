<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\ObjectManagerInterface;

class ListingSourceFactory
{
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly UiExports $exports,
        private readonly array $sources = []
    ) {
    }

    public function create(string $namespace, string $resource): UiListing
    {
        return $this->objects->create($this->sources[$namespace] ?? UiListing::class, [
            'namespace' => $namespace, 'resource' => $resource, 'discover' => true, 'exports' => $this->exports,
        ]);
    }
}
