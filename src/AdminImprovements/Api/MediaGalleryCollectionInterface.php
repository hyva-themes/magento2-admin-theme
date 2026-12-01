<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminImprovements\Api;

use Magento\Framework\View\Element\Block\ArgumentInterface;

interface MediaGalleryCollectionInterface extends ArgumentInterface
{
    public function getAssetIds(string $library): array;

    public function getOrderLabel(string $library): ?string;
}
