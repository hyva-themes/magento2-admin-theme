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

class HiddenControl implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if ($field['type'] !== 'select') {
            return null;
        }
        $options = array_column($field['options'], 'value');
        if (!$options || count(array_filter($options, 'is_scalar')) !== count($options)) {
            return null;
        }
        $selected = array_keys($options, $field['value']);
        $value = $options[$selected[array_key_last($selected)] ?? 0];

        $field['type'] = 'hidden';
        $field['value'] = is_bool($value) ? (int) $value : $value;
        return $field;
    }
}
