<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Form;

use Magento\CustomerSegment\Helper\Data as CustomerSegmentHelper;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Framework\ObjectManagerInterface;

/**
 * Adobe Commerce's "Customer Segments" select (Magento_CustomerSegment helper addSegmentFieldsToForm(), used by target
 * rules) prints a script that swaps the select's note between the "All" and "Specified" wording. The select is read
 * as Magento prints it without that script; its note is the one for the saved value.
 */
class CustomerSegmentNoteElement implements LegacyElementRecogniserInterface
{
    public function __construct(
        private readonly ObjectManagerInterface $objects,
        private readonly string $helper = CustomerSegmentHelper::class
    ) {
    }

    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
    {
        $html = $element->getData('after_element_html');
        if ((string) $element->getData('name') !== 'use_customer_segment' || !is_string($html) || $html === ''
            || !class_exists($this->helper) || !method_exists($this->helper, '_getChangeNoteMessageScript')
        ) {
            return null;
        }
        $method = new \ReflectionMethod($this->helper, '_getChangeNoteMessageScript');
        $expected = (string) $method->invoke($this->objects->get($this->helper), (string) $element->getHtmlId(), 'use_customer_segment-note');
        if (trim($html) !== trim($expected)) {
            return null;
        }
        return LegacyElementRecognisers::without($element, static fn (): array => $elements->element($element));
    }
}
