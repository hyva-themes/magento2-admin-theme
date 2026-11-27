<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\Data\Form\Element\AbstractElement;

class ShippingFreeMethod implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'select') {
            return null;
        }
        $cutoff = str_replace('_free_method', '_cutoff_cost', $field['id']);
        if ($cutoff !== $field['id'] && $form->getForm()->getElement($cutoff)) {
            $field['widget'] = ['kind' => 'shippingFreeMethod', 'cutoffId' => $cutoff];
        }
        return $field;
    }
}
