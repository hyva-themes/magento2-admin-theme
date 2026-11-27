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
use Magento\ReCaptchaAdminUi\Block\Adminhtml\System\Config\Form\Field\Notice;

class ReCaptchaNotice implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!$element->getRenderer() instanceof Notice) {
            return null;
        }

        return array_replace($field, [
            'type' => 'action',
            'controlBlock' => 'recaptchaNotice',
            'value' => '',
            'canInherit' => false,
        ]);
    }
}
