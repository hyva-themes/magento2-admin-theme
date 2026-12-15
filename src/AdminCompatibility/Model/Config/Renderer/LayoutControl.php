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

        // The normalised field (name, value, configPath, validation, inherit and disabled state) is passed as a second
        // argument; a frontend model may declare `getHyvaAdminField(AbstractElement $element, array $field = [])`.
        $control = $renderer->getHyvaAdminField($element, $field);
        return is_array($control) && !empty($control['controlBlock']) ? array_replace($field, $control) : null;
    }
}
