<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\Framework\Data\Form\Element\AbstractElement;

/**
 * Translates one element of a Magento PHP form (Magento\Framework\Data\Form) that a stock reading cannot cover,
 * such as an element with its own renderer that posts several inputs.
 *
 * Register it under LegacyFormExtensions::elements, keyed by the element or renderer class.
 */
interface LegacyElementAdapterInterface
{
    /**
     * Return the native fields (the shape LegacyFormElements::field() returns) whose inputs post exactly the names
     * and values the original element posts, or null to keep the complete form on the original Magento page.
     *
     * @return array<int, array>|null
     */
    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array;
}
