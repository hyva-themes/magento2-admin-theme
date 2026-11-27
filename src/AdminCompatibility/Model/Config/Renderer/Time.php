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
use Magento\Framework\Data\Form\Element\Time as TimeElement;

class Time implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        if (!$element instanceof TimeElement || $field['validation'] || !str_ends_with($field['name'], '[]')) {
            return null;
        }

        $parts = explode(',', (string) $field['value']);
        $field['value'] = count($parts) === 3 ? $parts : ['0', '0', '0'];
        $field['controlBlock'] = 'time';

        return $field;
    }
}
