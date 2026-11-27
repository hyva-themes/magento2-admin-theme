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
use Magento\Framework\Data\Form\Element\Label;
use Magento\Framework\Data\Form\Element\Multiselect;
use Magento\Framework\Phrase;

class Control implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] === 'obscure') {
            $field['value'] = empty((string) $element->getValue()) ? '' : '******';
            $field['type'] = 'password';
        } elseif ($field['type'] === 'label') {
            if (!in_array($element::class, [Label::class, Label::class . '\\Interceptor'], true)
                || $field['validation'] || $element->getBeforeElementHtml() || $element->getAfterElementHtml()
            ) {
                return null;
            }
            $value = $element->getValue();
            $field['value'] = is_string($value) || $value instanceof Phrase ? (string) $value : '';
            $field['bold'] = (bool) $element->getBold();
        } elseif ($field['type'] === 'multiselect' && ($field['disabled'] || $field['inherit'])
            && in_array($element::class, [Multiselect::class, Multiselect::class . '\\Interceptor'], true)
        ) {
            $field['multiselectDisabledMarker'] = true;
        }

        return $field;
    }
}
