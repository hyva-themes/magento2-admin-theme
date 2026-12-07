<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Product;

use Magento\Catalog\Model\Product;
use Magento\Framework\View\Element\UiComponentInterface;

/**
 * An attribute Magento's product form edits as a `dynamicRows` list, such as Adobe Commerce gift card amounts.
 * Declared in DI under `FormFields`' `rowFields`, keyed by attribute code.
 */
interface RowFieldInterface
{
    /**
     * @return array|null the product field, or null when the prepared rows have a shape the editor cannot reproduce
     */
    public function translate(UiComponentInterface $node, array $record, Product $product, bool $scoped): ?array;

    /**
     * Puts the rows of a rejected save back into the field and removes them from the posted values.
     */
    public function restoreRows(array &$posted, array &$field): bool;
}
