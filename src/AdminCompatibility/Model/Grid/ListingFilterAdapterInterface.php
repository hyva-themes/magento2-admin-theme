<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid;

use Magento\Framework\View\Element\UiComponentInterface;

interface ListingFilterAdapterInterface
{
    public function isAllowed(): bool;

    public function normalise(mixed $value): ?string;

    public function getFilter(UiComponentInterface $component, string $value): ?array;
}
