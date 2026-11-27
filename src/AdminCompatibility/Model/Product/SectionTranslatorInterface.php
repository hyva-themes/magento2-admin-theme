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

interface SectionTranslatorInterface
{
    /**
     * Return native fields or a template and its data. A custom editor declares the
     * preserved input prefixes it replaces and the number of inputs it renders.
     *
     * @return array{label?:string, fields?:array, template?:string, data?:array, replaces?:array, inputCount?:int}|null
     */
    public function translate(?UiComponentInterface $section, array $source, Product $product): ?array;
}
