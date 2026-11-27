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

class PaymentCountries implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'allowspecific' || !str_ends_with($field['id'], '_allowspecific')) {
            return null;
        }

        $field['type'] = 'select';
        $field['widget'] = [
            'kind' => 'paymentCountries',
            'countriesId' => substr($field['id'], 0, -strlen('allowspecific')) . 'specificcountry',
        ];

        return $field;
    }
}
