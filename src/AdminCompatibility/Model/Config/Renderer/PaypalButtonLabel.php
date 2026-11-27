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

class PaypalButtonLabel implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $prefix = strstr($field['id'], '_express_checkout_frontend_', true);
        if ($prefix === false || $field['type'] !== 'select') {
            return null;
        }

        $field['widget'] = [
            'kind' => 'paypalButtonLabel',
            'fundingId' => $prefix . '_express_checkout_frontend_features_disable_funding_options',
            'canAddCredit' => str_starts_with($prefix, 'payment_us_'),
            'creditLabel' => (string) __('Credit'),
        ];

        return $field;
    }
}
