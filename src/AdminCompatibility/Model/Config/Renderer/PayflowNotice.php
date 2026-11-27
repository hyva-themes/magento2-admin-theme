<?php
/**
 * Hyvä Themes - https://hyva.io
 * Copyright © Hyvä Themes. All rights reserved.
 * See COPYING.txt for license details.
 */

declare(strict_types=1);

namespace Hyva\AdminCompatibility\Model\Config\Renderer;

use Hyva\AdminCompatibility\Model\Config\PayflowCredentials;
use Hyva\AdminCompatibility\Model\Config\PreparedForm;
use Magento\Framework\Data\Form\Element\AbstractElement;
use Magento\Paypal\Block\Adminhtml\System\Config\Payflowlink\Advanced;

class PayflowNotice implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!PayflowCredentials::supports($element->getFieldConfig())) {
            return null;
        }

        $method = $element->getRenderer() instanceof Advanced ? __('PayPal Payments Advanced') : __('PayPal Payflow Link');
        return array_replace($field, [
            'type' => 'display',
            'label' => (string) __('PayPal account setup'),
            'items' => [__('AVS: No'), __('CSC: No'), __('Enable Secure Token: Yes')],
            'comment' => (string) __('In %1, go to Service Settings → Hosted Checkout Pages → Set Up and apply these settings.', $method),
            'controlBlock' => 'displayValue',
            'canInherit' => false,
        ]);
    }
}
