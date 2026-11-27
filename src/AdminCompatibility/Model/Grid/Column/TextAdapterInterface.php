<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Grid\Column;

use Magento\Framework\View\Element\UiComponentInterface;

interface TextAdapterInterface
{
    public function supports(UiComponentInterface $column): bool;

    /** Return null when the prepared value cannot be represented as text. */
    public function normalise(mixed $value): ?string;
}
