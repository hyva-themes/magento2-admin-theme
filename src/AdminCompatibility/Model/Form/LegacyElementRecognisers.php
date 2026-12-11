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
 * The declared recognisers of module markup around stock PHP form elements (LegacyElementRecogniserInterface).
 */
class LegacyElementRecognisers
{
    /**
     * @param LegacyElementRecogniserInterface[] $recognisers
     */
    public function __construct(private readonly array $recognisers = [])
    {
    }

    /**
     * @return array<int, array>|null
     * @throws LegacyFormRejected
     */
    public function translate(AbstractElement $element, LegacyFormElements $elements): ?array
    {
        foreach ($this->recognisers as $recogniser) {
            $fields = $recogniser instanceof LegacyElementRecogniserInterface ? $recogniser->translate($element, $elements) : null;
            if ($fields !== null) {
                return array_values($fields);
            }
        }
        return null;
    }

    /**
     * Run a translation of the element without the given markup after it, as Magento would print the element alone.
     */
    // phpcs:ignore Magento2.Functions.StaticFunction.StaticFunction -- Shared by recognisers without dispatcher state.
    public static function without(AbstractElement $element, callable $translate): mixed
    {
        $after = $element->getData('after_element_html');
        $element->unsetData('after_element_html');
        try {
            return $translate();
        } finally {
            $element->setData('after_element_html', $after);
        }
    }
}
