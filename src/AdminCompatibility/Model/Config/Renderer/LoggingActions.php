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
use Magento\Logging\Block\Adminhtml\System\Config\Actions;

/**
 * Admin Actions Logging **Enabled Actions**: one checkbox per prepared event group, submitted with Magento's
 * `__empty` marker so clearing every group is saved too.
 */
class LoggingActions implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer instanceof Actions || $field['validation'] || $field['canInherit']) {
            return null;
        }

        $choices = [];
        foreach ($renderer->getLabels() as $value => $label) {
            if (!is_string($value) || !preg_match('/\A[\w.\-]+\z/', $value)) {
                return null;
            }
            $choices[] = ['value' => $value, 'label' => (string) $label, 'checked' => (bool) $renderer->getIsChecked($value)];
        }

        return array_replace($field, [
            'type' => 'display',
            'controlBlock' => 'checkboxes',
            'choices' => $choices,
            'widget' => ['kind' => 'checkboxes'],
        ]);
    }
}
