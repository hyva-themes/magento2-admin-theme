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
 * Reads a stock PHP form element that a module dresses with its own markup (a script or a chooser printed as the
 * element's `after_element_html`), recognised by that exact markup rather than by class. Register it under
 * LegacyElementRecognisers::recognisers in etc/adminhtml/di.xml.
 */
interface LegacyElementRecogniserInterface
{
    /**
     * The element's fields, like LegacyFormElements::element(), or null when the element is not the one this class
     * knows (the stock translation then applies). Throw LegacyFormRejected for a recognised element in a shape the
     * class cannot carry.
     *
     * @return array<int, array>|null
     * @throws LegacyFormRejected
     */
    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array;
}
