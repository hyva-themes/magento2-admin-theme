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

class LayoutControl implements FieldRendererInterface
{
    public function translate(AbstractElement $element, PreparedForm $form, array $field): ?array
    {
        $renderer = $element->getRenderer();
        if (!$renderer || !method_exists($renderer, 'getHyvaAdminField')) {
            return null;
        }

        $control = $renderer->getHyvaAdminField($element);
        return is_array($control) && !empty($control['controlBlock']) ? array_replace($field, $control) : null;
    }
}
